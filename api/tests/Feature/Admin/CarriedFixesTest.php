<?php

use App\Cleaning\IssueCode;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

const FIXTURE = __DIR__.'/../../Fixtures/evcs-fixture.xlsx';

/** The fixture with one cell changed, as the next export after the Commission edited a row. */
function fixtureWith(int $sheetRow, string $header, string $value): string
{
    $book = IOFactory::load(FIXTURE);
    $sheet = $book->getActiveSheet();
    foreach ($sheet->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
        if (trim((string) $cell->getValue()) === $header) {
            $sheet->setCellValue($cell->getColumn().$sheetRow, $value);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'fx').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

/** @return list<string> */
function codesOf(ImportBatch $batch, int $sourceRow): array
{
    return DB::table('import_issues')->where('import_id', $batch->id)->where('source_row', $sourceRow)->orderBy('code')->pluck('code')->all();
}

beforeEach(function () {
    $this->importer = app(LicenceImporter::class);
    $this->actingAs(User::factory()->create(), 'sanctum');

    // The live import: row 8's capacity corrected, row 11 left out.
    $this->live = $this->importer->stage(FIXTURE, 'evcs-fixture.xlsx');
    $this->patchJson("/api/admin/imports/{$this->live->id}/rows/8", ['capacity_kw' => 22])->assertOk();
    $this->postJson("/api/admin/imports/{$this->live->id}/rows/11/exclude", ['reason' => 'Test site, not a real charger'])->assertOk();
    $this->postJson("/api/admin/imports/{$this->live->id}/confirm")->assertOk();
    $this->live->refresh();
});

it('applies the live corrections and left-out rows again to an unchanged export', function () {
    $next = $this->importer->stage(FIXTURE, 'next.xlsx');

    expect($next->carried_fixes['from_import'])->toBe($this->live->id)
        ->and($next->carried_fixes['not_applied'])->toBe([])
        ->and(collect($next->carried_fixes['applied'])->map(fn ($a) => [$a['kind'], $a['source_row']])->all())->toBe([['corrected', 8], ['excluded', 11]])
        ->and($next->carried_fixes['applied'][0]['fields'])->toEqual(['capacity_kw' => ['from' => '220', 'to' => '22']])
        ->and($next->carried_fixes['applied'][1]['why'])->toBe('Test site, not a real charger')
        // Same data as the live import, same score.
        ->and($next->rows_imported)->toBe($this->live->rows_imported)
        ->and((float) $next->health_score)->toBe((float) $this->live->health_score)
        ->and($next->issue_counts['kw_mismatch'])->toBe(0)
        ->and(codesOf($next, 8))->toBe(['manual_fix'])
        ->and(codesOf($next, 11))->toBe(['row_excluded']);

    $context = json_decode((string) DB::table('import_issues')->where('import_id', $next->id)->where('code', 'manual_fix')->value('context'), true);
    expect($context['carried_from'])->toBe($this->live->id);
});

it('keeps carrying them, import after import', function () {
    $second = $this->importer->stage(FIXTURE, 'second.xlsx');
    $this->importer->confirm($second);

    $third = $this->importer->stage(FIXTURE, 'third.xlsx');
    expect($third->carried_fixes['from_import'])->toBe($second->id)
        ->and($third->carried_fixes['applied'])->toHaveCount(2)
        ->and($third->issue_counts['kw_mismatch'])->toBe(0);
});

it('lets the export win where the Commission changed the row, and says so', function () {
    $next = $this->importer->stage(fixtureWith(8, 'KAPASITI PEPASANGAN(kW)', '230'), 'next.xlsx');

    expect($next->carried_fixes['applied'])->toHaveCount(1)
        ->and($next->carried_fixes['applied'][0]['kind'])->toBe('excluded')
        ->and($next->carried_fixes['not_applied'])->toHaveCount(1)
        ->and($next->carried_fixes['not_applied'][0])->toMatchArray([
            'kind' => 'corrected',
            'reason' => 'the row changed in the new export',
            'fields' => ['capacity_kw' => ['from' => '220', 'to' => '22']],
        ])
        ->and(codesOf($next, 8))->toBe(['kw_mismatch'])
        ->and((float) DB::table('site_rows')->where('import_id', $next->id)->where('source_row', 8)->value('capacity_kw'))->toEqual(230.0);
});

it('carries a row corrected twice by its first fingerprint', function () {
    $pending = $this->importer->stage(FIXTURE, 'next.xlsx');
    $this->patchJson("/api/admin/imports/{$pending->id}/rows/8", ['charger_spec' => '22kW AC : 1 unit (fast)'])->assertOk();
    $this->importer->confirm($pending);

    $again = $this->importer->stage(FIXTURE, 'again.xlsx');
    expect($again->carried_fixes['not_applied'])->toBe([])
        ->and($again->carried_fixes['applied'][0]['fields'])->toHaveKeys(['capacity_kw', 'charger_spec']);
});

it('works out the fingerprint of a correction made before fingerprints were kept', function () {
    $issue = DB::table('import_issues')->where('import_id', $this->live->id)->where('code', IssueCode::ManualFix->value)->first();
    $context = json_decode((string) $issue->context, true);
    unset($context['fingerprint']);
    DB::table('import_issues')->where('id', $issue->id)->update(['context' => json_encode($context)]);
    $excluded = DB::table('import_issues')->where('import_id', $this->live->id)->where('code', IssueCode::RowExcluded->value)->first();
    $context = json_decode((string) $excluded->context, true);
    unset($context['fingerprint']);
    DB::table('import_issues')->where('id', $excluded->id)->update(['context' => json_encode($context)]);

    $next = $this->importer->stage(FIXTURE, 'next.xlsx');

    expect($next->carried_fixes['applied'])->toHaveCount(1)
        ->and($next->carried_fixes['applied'][0]['kind'])->toBe('corrected')
        ->and($next->carried_fixes['not_applied'][0])->toMatchArray(['kind' => 'excluded', 'reason' => 'made before fixes were remembered']);
});

it('has nothing to carry when the live import has no fixes', function () {
    DB::table('import_issues')->where('import_id', $this->live->id)->whereIn('code', ['manual_fix', 'row_excluded'])->delete();

    expect($this->importer->stage(FIXTURE, 'next.xlsx')->carried_fixes)->toBeNull();
});

it('shows what was carried in the upload response', function () {
    $this->post('/api/admin/imports', ['file' => new UploadedFile(fixtureWith(8, 'KAPASITI PEPASANGAN(kW)', '230'), 'next.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.carried_fixes.from_import', $this->live->id)
        ->assertJsonCount(1, 'data.carried_fixes.applied')
        ->assertJsonCount(1, 'data.carried_fixes.not_applied');
});
