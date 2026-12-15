<?php

use App\Audit\AuditAction;
use App\Import\LicenceImporter;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

const LIVE_EDIT_FIXTURE = __DIR__.'/../../Fixtures/evcs-fixture.xlsx';

/** A row that is not in the fixture export. */
function newRow(array $override = []): array
{
    return $override + [
        'licence_no' => 'LA 12/1/16/99 (D-EVCS)',
        'holder_name' => 'NEW CHARGE SDN BHD',
        'address' => 'Lot 1, Jalan Baru',
        'state' => 'SELANGOR',
        'district' => 'PETALING',
        'charger_spec' => '22kW AC : 2 unit',
        'units_ac' => 2,
        'units_dc' => 0,
        'capacity_kw' => 44,
        'validity' => '1/3/2026 - 28/2/2036',
        'reason' => 'Licence issued after the last export',
    ];
}

/** The fixture with row 16's licence number set, as an export that now has that licence. */
function fixtureWithLicence(string $licence): string
{
    $book = IOFactory::load(LIVE_EDIT_FIXTURE);
    $book->getActiveSheet()->setCellValue('B16', $licence);
    $path = tempnam(sys_get_temp_dir(), 'fx').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

beforeEach(function () {
    $this->importer = app(LicenceImporter::class);
    $this->actingAs(User::factory()->create(), 'sanctum');

    // The live import, with row 8 corrected.
    $this->live = $this->importer->stage(LIVE_EDIT_FIXTURE, 'evcs-fixture.xlsx');
    $this->patchJson("/api/admin/imports/{$this->live->id}/rows/8", ['capacity_kw' => 22])->assertOk();
    $this->importer->confirm($this->live);
    $this->live->refresh();
});

it('opens the live data for editing, with its fixes', function () {
    $response = $this->postJson('/api/admin/imports/edit')->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.edit_of', $this->live->id)
        ->assertJsonPath('data.filename', 'evcs-fixture.xlsx')
        ->assertJsonPath('data.carried_fixes', null)
        ->assertJsonStructure(['data' => ['comparison' => ['totals']]]);

    // A copy: same rows, issues and score; the correction keeps its fingerprint.
    $edit = ImportBatch::findOrFail($response->json('data.id'));
    $fix = fn (int $id) => json_decode((string) DB::table('import_issues')->where('import_id', $id)->where('code', 'manual_fix')->value('context'), true);
    expect($edit->rows_imported)->toBe($this->live->rows_imported)
        ->and($edit->rows_read)->toBe($this->live->rows_read)
        ->and($edit->issue_counts)->toEqual($this->live->issue_counts)
        ->and((float) $edit->health_score)->toBe((float) $this->live->health_score)
        ->and($edit->comparison['licences']['changed'])->toBe(0)
        ->and($fix($edit->id))->toEqual($fix($this->live->id))
        ->and(AuditLog::where('action', AuditAction::ImportEditStarted)->sole()->details['edit_of'])->toBe($this->live->id);
});

it('does not need the uploaded file', function () {
    DB::table('import_files')->delete();

    $this->postJson('/api/admin/imports/edit')->assertCreated()->assertJsonPath('data.rows_imported', $this->live->rows_imported);
});

it('has nothing to edit without a live import', function () {
    ImportBatch::query()->update(['status' => ImportBatch::STATUS_ROLLED_BACK]);

    $this->postJson('/api/admin/imports/edit')->assertConflict()
        ->assertJson(['message' => 'There is no live import to edit']);
});

it('needs the Import page', function () {
    $admin = User::factory()->create(['permissions' => ['ops']]);

    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/imports/edit')->assertForbidden();
    $this->actingAs($admin, 'sanctum')->postJson("/api/admin/imports/{$this->live->id}/rows", newRow())->assertForbidden();
});

it('adds a row to a pending import, cleaned and marked as added', function () {
    $edit = $this->importer->stageEdit();

    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow())->assertCreated()
        ->assertJsonPath('data.source_row', 18)
        ->assertJsonPath('data.import.rows_imported', $this->live->rows_imported + 1)
        ->assertJsonPath('data.import.issue_counts.row_added', 1)
        ->assertJsonPath('data.import.comparison.licences.added', 1);

    $row = DB::table('site_rows')->where('import_id', $edit->id)->where('source_row', 18)->first();
    expect($row->licence_no)->toBe('LA 12/1/16/99 (D-EVCS)')
        ->and($row->district)->toBe('PETALING')
        ->and((int) $row->units_total)->toBe(2)
        ->and($row->valid_from)->toBe('2026-03-01')
        ->and(DB::table('import_issues')->where('import_id', $edit->id)->where('source_row', 18)->pluck('code')->all())->toBe(['row_added']);

    $log = AuditLog::where('action', AuditAction::ImportRowAdded)->sole();
    expect($log->details['reason'])->toBe('Licence issued after the last export')
        ->and($log->details['values']['licence_no'])->toBe('LA 12/1/16/99 (D-EVCS)');

    // Live once confirmed, on the public pages.
    $this->postJson("/api/admin/imports/{$edit->id}/confirm")->assertOk();
    $this->getJson('/api/sites?q=NEW CHARGE')->assertOk()->assertJsonPath('meta.total', 1);
});

it('checks the new row', function () {
    $edit = $this->importer->stageEdit();

    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow(['reason' => '']))->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow(['units_ac' => -1]))->assertUnprocessable()->assertJsonValidationErrors('units_ac');
    $this->postJson("/api/admin/imports/{$this->live->id}/rows", newRow())->assertConflict();
});

it('removes an added row that is left out', function () {
    $edit = $this->importer->stageEdit();
    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow())->assertCreated();

    $this->postJson("/api/admin/imports/{$edit->id}/rows/18/exclude", ['reason' => 'Added by mistake'])->assertOk()
        ->assertJsonPath('data.import.rows_imported', $this->live->rows_imported)
        ->assertJsonPath('data.import.issue_counts.row_added', 0)
        ->assertJsonPath('data.import.issue_counts.row_excluded', 0);
    expect(DB::table('import_issues')->where('import_id', $edit->id)->where('source_row', 18)->exists())->toBeFalse();
});

it('adds the row again on the next import, as corrected', function () {
    $edit = $this->importer->stageEdit();
    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow())->assertCreated();
    $this->patchJson("/api/admin/imports/{$edit->id}/rows/18", ['capacity_kw' => 50])->assertOk();
    $this->importer->confirm($edit);

    $next = $this->importer->stage(LIVE_EDIT_FIXTURE, 'next.xlsx');

    expect($next->carried_fixes['not_applied'])->toBe([])
        ->and(collect($next->carried_fixes['applied'])->pluck('kind')->all())->toBe(['corrected', 'added'])
        ->and($next->carried_fixes['applied'][1]['licence_no'])->toBe('LA 12/1/16/99 (D-EVCS)')
        ->and($next->carried_fixes['applied'][1]['why'])->toBe('Licence issued after the last export')
        ->and($next->rows_imported)->toBe($this->live->rows_imported + 1)
        ->and((float) DB::table('site_rows')->where('import_id', $next->id)->where('licence_no', 'LA 12/1/16/99 (D-EVCS)')->value('capacity_kw'))->toBe(50.0);
});

it('lets the export win once it has the added licence', function () {
    $edit = $this->importer->stageEdit();
    $this->postJson("/api/admin/imports/{$edit->id}/rows", newRow())->assertCreated();
    $this->importer->confirm($edit);

    $next = $this->importer->stage(fixtureWithLicence('LA 12/1/16/99 (D-EVCS)'), 'next.xlsx');

    expect($next->carried_fixes['not_applied'])->toHaveCount(1)
        ->and($next->carried_fixes['not_applied'][0])->toMatchArray(['kind' => 'added', 'licence_no' => 'LA 12/1/16/99 (D-EVCS)', 'reason' => 'the new export has this licence'])
        ->and(DB::table('site_rows')->where('import_id', $next->id)->where('licence_no', 'LA 12/1/16/99 (D-EVCS)')->count())->toBe(1)
        ->and($next->issue_counts['row_added'])->toBe(0);
});

it('finds any row of the import by licence or holder', function () {
    $edit = $this->importer->stageEdit();

    $this->getJson("/api/admin/imports/{$edit->id}/rows?q=kineta")->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.q', 'kineta')
        ->assertJsonPath('data.0.values.holder_name', 'KINETA SDN BHD');
    $this->getJson("/api/admin/imports/{$edit->id}/rows?q=12/1/16/13")->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson("/api/admin/imports/{$edit->id}/rows?q=100%")->assertOk()->assertJsonPath('meta.total', 0);
});
