<?php

use App\Audit\AuditAction;
use App\Import\LicenceImporter;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/**
 * The fixture workbook after $edit, as an upload. Rows are sheet rows: the
 * header is row 1.
 *
 * @param  Closure(Worksheet): void  $edit
 */
function editedFixture(Closure $edit, string $name = 'next-export.xlsx'): UploadedFile
{
    $book = IOFactory::load(__DIR__.'/../../Fixtures/evcs-fixture.xlsx');
    $edit($book->getActiveSheet());
    $path = tempnam(sys_get_temp_dir(), 'wb').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, $name, null, null, true);
}

/** Adds $delta to the number under a header (e.g. "AC") on a sheet row. */
function bumpCell(Worksheet $sheet, string $header, int $row, int $delta): void
{
    foreach ($sheet->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
        if (trim((string) $cell->getValue()) === $header) {
            $address = $cell->getColumn().$row;
            $sheet->setCellValue($address, (int) $sheet->getCell($address)->getValue() + $delta);

            return;
        }
    }
    throw new RuntimeException("No column {$header}");
}

function stage(UploadedFile $file): array
{
    return test()->post('/api/admin/imports', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data');
}

beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
});

it('compares a new export with the live import', function () {
    $live = importFixture();
    $licence = DB::table('sites')->where('source_row', 9)->value('licence_no');
    $units = (int) DB::table('sites')->where('licence_no', $licence)->sum(DB::raw('units_ac + units_dc'));

    // Drop the last two rows, and give row 9 one more AC unit.
    $data = stage(editedFixture(function (Worksheet $sheet): void {
        $sheet->removeRow(16, 2);
        bumpCell($sheet, 'AC', 9, 1);
    }));

    $comparison = $data['comparison'];
    $changed = collect($comparison['changed'])->firstWhere('licence_no', $licence);

    expect($data['status'])->toBe('pending')
        ->and($comparison['against_import_id'])->toBe($live->id)
        ->and($comparison['totals']['rows'])->toBe(['before' => 15, 'after' => 13])
        ->and($comparison['licences']['removed'])->toBe(2)
        ->and($comparison['licences']['added'])->toBe(0)
        ->and(count($comparison['removed']))->toBe(2)
        ->and($changed['changes'])->toContain(['field' => 'units', 'before' => $units, 'after' => $units + 1])
        ->and(array_column($comparison['warnings'], 'code'))->toContain('rows_dropped', 'licences_removed')
        // The live data is untouched until it is confirmed.
        ->and(DB::table('sites')->count())->toBe(15);
});

it('refuses a file identical to the live import', function () {
    $live = importFixture();

    $this->post('/api/admin/imports', ['file' => fixtureUpload()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => "identical to the live import (#{$live->id})"]);

    expect(ImportBatch::count())->toBe(1);
});

it('confirms a pending import and keeps the one it replaces', function () {
    $first = importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));

    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.id', $data['id']);

    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $data['id'])->assertJsonPath('data.sites', 14);
    expect(ImportBatch::find($data['id'])->confirmed_at)->not->toBeNull()
        ->and(DB::table('site_rows')->where('import_id', $first->id)->count())->toBe(15);

    // A second confirm, or confirming the old live import, is a conflict.
    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertConflict();
    $this->postJson("/api/admin/imports/{$first->id}/confirm")->assertConflict();
});

it('keeps the rows and files of the last five confirmed imports only', function () {
    $first = importFixture();
    foreach ([17, 16, 15, 14, 13] as $row) {
        $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow($row)));
        $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertOk();
    }

    $kept = DB::table('site_rows')->distinct()->orderBy('import_id')->pluck('import_id')->all();
    expect($kept)->toHaveCount(5)->not->toContain($first->id)
        ->and(DB::table('import_issues')->where('import_id', $first->id)->exists())->toBeFalse()
        ->and(DB::table('import_files')->orderBy('import_id')->pluck('import_id')->all())->toBe($kept);

    $history = $this->getJson('/api/admin/imports')->assertOk();
    expect(collect($history->json('data'))->firstWhere('id', $first->id)['has_file'])->toBeFalse()
        ->and($history->json('meta.roll_back_ids'))->toHaveCount(4);
});

it('rolls back to any kept earlier import', function () {
    $first = importFixture();
    $ids = [];
    foreach ([17, 16] as $row) {
        $ids[] = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow($row)))['id'];
        $this->postJson('/api/admin/imports/'.end($ids).'/confirm')->assertOk();
    }
    $this->getJson('/api/admin/imports')->assertJsonPath('meta.roll_back_ids', [$ids[0], $first->id]);

    $this->postJson('/api/admin/imports/rollback', ['to' => $first->id])->assertOk()->assertJsonPath('data.id', $first->id);

    expect(ImportBatch::whereIn('id', $ids)->pluck('status')->unique()->all())->toBe(['rolled_back']);
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $first->id)->assertJsonPath('data.sites', 15);
    $this->getJson('/api/admin/imports')->assertJsonPath('meta.live_id', $first->id)->assertJsonPath('meta.roll_back_ids', []);
});

it('refuses to roll back to an import that is not kept or not earlier', function () {
    $first = importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertOk();

    foreach ([$data['id'], 999999] as $to) {
        $this->postJson('/api/admin/imports/rollback', ['to' => $to])
            ->assertConflict()->assertJsonPath('message', 'That import is not one of the kept earlier imports');
    }
    $this->postJson('/api/admin/imports/rollback', ['to' => 'x'])->assertUnprocessable();
    expect(LicenceImporter::live()->id)->toBe($data['id']);
});

it('downloads the uploaded file of a kept import, and records it', function () {
    importFixture();
    $upload = editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17), 'Export Dec 2026.xlsx');
    $bytes = file_get_contents($upload->getRealPath());
    $data = stage($upload);

    $response = $this->get("/api/admin/imports/{$data['id']}/file")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('Content-Disposition', 'attachment; filename="Export Dec 2026.xlsx"');
    expect($response->getContent())->toBe($bytes);

    $log = AuditLog::where('action', AuditAction::ImportFileDownloaded)->sole();
    expect($log->target)->toBe("import #{$data['id']}")->and($log->details)->toEqual(['filename' => 'Export Dec 2026.xlsx']);
});

it('drops the file of a discarded import', function () {
    importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $this->postJson("/api/admin/imports/{$data['id']}/discard")->assertOk();

    $this->getJson("/api/admin/imports/{$data['id']}/file")->assertNotFound();
});

it('lets only admins with the Import page download a file', function () {
    $live = importFixture();
    $this->actingAs(User::factory()->create(['permissions' => ['ops']]), 'sanctum')
        ->get("/api/admin/imports/{$live->id}/file")->assertForbidden();
});

it('discards a pending import without touching the live data', function () {
    importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));

    $this->postJson("/api/admin/imports/{$data['id']}/discard")->assertOk()->assertJsonPath('data.status', 'discarded');

    expect(DB::table('site_rows')->where('import_id', $data['id'])->exists())->toBeFalse()
        ->and(DB::table('sites')->count())->toBe(15);
    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertConflict();
    $this->postJson("/api/admin/imports/{$data['id']}/discard")->assertConflict();
});

it('discards an unconfirmed import when a new file is uploaded', function () {
    importFixture();
    $older = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $newer = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(16)));

    expect(ImportBatch::find($older['id'])->status)->toBe('discarded')
        ->and(ImportBatch::where('status', 'pending')->pluck('id')->all())->toBe([$newer['id']]);
});

it('rolls back to the previous import', function () {
    $first = importFixture();
    $this->getJson('/api/admin/imports')->assertJsonPath('meta.roll_back_to_id', null);

    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertOk();
    $this->getJson('/api/admin/imports')->assertJsonPath('meta', [
        'live_id' => $data['id'], 'pending_id' => null, 'roll_back_to_id' => $first->id, 'roll_back_ids' => [$first->id],
    ]);

    $this->postJson('/api/admin/imports/rollback')->assertOk()->assertJsonPath('data.id', $first->id);

    expect(ImportBatch::find($data['id'])->status)->toBe('rolled_back');
    $this->getJson('/api/stats/overview')->assertJsonPath('meta.import_id', $first->id)->assertJsonPath('data.sites', 15);
    // Nothing before the first import.
    $this->postJson('/api/admin/imports/rollback')->assertConflict();
});

it('does not roll back while an import is pending', function () {
    importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertOk();
    $pending = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(16)));

    $this->getJson('/api/admin/imports')->assertJsonPath('meta.pending_id', $pending['id'])->assertJsonPath('meta.roll_back_to_id', null);
    $this->postJson('/api/admin/imports/rollback')->assertConflict()->assertJsonPath('message', 'Confirm or discard the pending import first');
});

it('shows one import with its comparison', function () {
    importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));

    $this->getJson("/api/admin/imports/{$data['id']}")->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.comparison.totals.rows', ['before' => 15, 'after' => 14]);
    $this->getJson('/api/admin/imports/999999')->assertNotFound();
});

it('allows one import action at a time', function () {
    importFixture();
    $data = stage(editedFixture(fn (Worksheet $sheet) => $sheet->removeRow(17)));
    $lock = Cache::lock('evcs-import', 600);
    $lock->get();

    $this->postJson("/api/admin/imports/{$data['id']}/confirm")->assertStatus(409);
    $this->postJson("/api/admin/imports/{$data['id']}/discard")->assertStatus(409);
    $this->postJson('/api/admin/imports/rollback')->assertStatus(409);

    $lock->release();
    expect(ImportBatch::find($data['id'])->status)->toBe('pending');
});
