<?php

use App\Audit\AuditAction;
use App\Cleaning\IssueCode;
use App\Import\ImportRowEditor;
use App\Import\LicenceImporter;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/** The fixture cut down to its first data row, renumbered as a new licence: a file with one licence. */
function oneLicenceFile(string $licence): string
{
    $book = IOFactory::load(__DIR__.'/../../Fixtures/evcs-fixture.xlsx');
    $sheet = $book->getActiveSheet();
    $sheet->removeRow(3, $sheet->getHighestRow());
    $sheet->setCellValue('B2', $licence);
    $path = tempnam(sys_get_temp_dir(), 'one').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

/** @return list<string> */
function licencesOf(ImportBatch $batch): array
{
    return DB::table('site_rows')->where('import_id', $batch->id)->distinct()->orderBy('licence_no')->pluck('licence_no')->all();
}

beforeEach(function () {
    $this->importer = app(LicenceImporter::class);
    $this->live = $this->importer->import(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', 'evcs-fixture.xlsx');
});

it('merges a file with one new licence: every live licence is kept', function () {
    $merged = $this->importer->stage(oneLicenceFile('LA 12/1/16/500 (D-EVCS)'), 'one.xlsx', merge: true);

    expect(licencesOf($merged))->toBe(collect([...licencesOf($this->live), 'LA 12/1/16/500 (D-EVCS)'])->unique()->sort()->values()->all())
        ->and($merged->rows_imported)->toBe($this->live->rows_imported + 1)
        ->and($merged->merge)->toMatchArray(['from_import' => $this->live->id, 'kept_licences' => count(licencesOf($this->live))])
        ->and($merged->comparison['licences'])->toMatchArray(['added' => 1, 'removed' => 0]);

    // The same file replacing the live data leaves one licence.
    $replaced = $this->importer->stage(oneLicenceFile('LA 12/1/16/500 (D-EVCS)'), 'one.xlsx');
    expect(licencesOf($replaced))->toBe(['LA 12/1/16/500 (D-EVCS)'])
        ->and($replaced->merge)->toBeNull();
});

it('replaces the rows of a licence the file has, and keeps the licence it does not', function () {
    // The next export drops the last licence and changes the capacity of another.
    $next = __DIR__.'/../../Fixtures/evcs-fixture-next.xlsx';
    $replaced = $this->importer->stage($next, 'next.xlsx');
    $gone = array_values(array_diff(licencesOf($this->live), licencesOf($replaced)));
    expect($gone)->toHaveCount(1);

    $merged = $this->importer->stage($next, 'next.xlsx', merge: true);
    expect(licencesOf($merged))->toBe(licencesOf($this->live))
        ->and($merged->comparison['licences']['removed'])->toBe(0)
        ->and($merged->comparison['licences']['changed'])->toBe($replaced->comparison['licences']['changed'])
        ->and($merged->merge['kept_licences'])->toBe(1)
        ->and(ImportBatch::where('status', ImportBatch::STATUS_PENDING)->count())->toBe(1);

    // Its health score counts the kept rows as source rows.
    $flagged = DB::table('import_issues')->where('import_id', $merged->id)->whereIn('code', ['duplicate_licence', 'spec_unparsed', 'kw_mismatch', 'date_invalid', 'exact_duplicate'])->distinct()->count('source_row');
    expect((float) $merged->health_score)->toBe(round(($merged->rows_read - $flagged) / $merged->rows_read * 100, 1));
});

it('keeps the fixes of the licences it keeps, and carries the others by fingerprint', function () {
    // In the live data: the last licence left out, and a capacity corrected on a licence the file has.
    $editor = app(ImportRowEditor::class);
    $next = __DIR__.'/../../Fixtures/evcs-fixture-next.xlsx';
    $gone = array_values(array_diff(licencesOf($this->live), licencesOf($this->importer->stage($next, 'next.xlsx'))))[0];
    $edit = $this->importer->stageEdit();
    $goneRow = (int) DB::table('site_rows')->where('import_id', $edit->id)->where('licence_no', $gone)->value('source_row');
    $editor->exclude($edit, $goneRow, 'Test site');
    $editor->correct($edit, 8, ['capacity_kw' => 22]);
    $live = $this->importer->confirm($edit->refresh());

    $merged = $this->importer->stage($next, 'next.xlsx', merge: true);

    // The left-out licence stays left out, with its reason, and is not imported.
    expect(licencesOf($merged))->not->toContain($gone)
        ->and(DB::table('import_issues')->where('import_id', $merged->id)->where('code', IssueCode::RowExcluded->value)->value('message'))->toContain('Test site')
        // The correction on a licence in the file is carried as usual.
        ->and(collect($merged->carried_fixes['applied'])->pluck('kind')->all())->toBe(['corrected'])
        ->and($merged->carried_fixes['not_applied'])->toBe([])
        ->and($merged->issue_counts['row_excluded'])->toBe(1)
        ->and($merged->issue_counts['manual_fix'])->toBe(1)
        ->and($merged->merge['from_import'])->toBe($live->id);
});

it('merges through the upload endpoint when asked, and replaces by default', function () {
    $admin = User::factory()->create();
    $this->actingAs($admin, 'sanctum');
    $file = fn () => new UploadedFile(oneLicenceFile('LA 12/1/16/501 (D-EVCS)'), 'one.xlsx', null, null, true);

    $this->postJson('/api/admin/imports', ['file' => $file(), 'mode' => 'merge'])->assertCreated()
        ->assertJsonPath('data.merge.kept_licences', count(licencesOf($this->live)))
        ->assertJsonPath('data.comparison.licences.removed', 0);
    expect(AuditLog::where('action', AuditAction::ImportStaged->value)->latest('id')->first()->details['kept_licences'])->toBe(count(licencesOf($this->live)));

    $this->postJson('/api/admin/imports', ['file' => $file()])->assertCreated()
        ->assertJsonPath('data.merge', null)
        ->assertJsonPath('data.rows_imported', 1);
    $this->postJson('/api/admin/imports', ['file' => $file(), 'mode' => 'append'])->assertUnprocessable()->assertJsonValidationErrors('mode');
});
