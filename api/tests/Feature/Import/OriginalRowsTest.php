<?php

use App\Import\LicenceImporter;
use App\Import\OriginalRows;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// "Original data" (view=st) is every row as ST exported it: a corrected row
// counts with its values as exported, a left-out row counts too, an added row
// does not. "Cleaned data" shows the corrections and leaves the others out.
beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->pending = app(LicenceImporter::class)->stage(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', 'evcs-fixture.xlsx');
    $this->exported = fn (int $sourceRow): object => DB::table('site_rows')->where('import_id', $this->pending->id)->where('source_row', $sourceRow)->first();
    $this->row = ($this->exported)(6);
});

function confirmPending(object $test): void
{
    $test->postJson("/api/admin/imports/{$test->pending->id}/confirm")->assertOk();
}

/** @return array{units_ac: int, units_dc: int} the units of Original data, summed */
function originalUnits(object $test): array
{
    $st = $test->getJson('/api/stats/overview?view=st')->assertOk()->json('data');

    return ['units_ac' => $st['units_ac'], 'units_dc' => $st['units_dc']];
}

/** The reconciliation on Data Quality adds up to Original data. */
function expectReconciled(object $test): void
{
    $r = $test->getJson('/api/data-quality')->assertOk()->json('data.reconciliation');
    foreach (['units_ac', 'units_dc'] as $kind) {
        expect($r['imported'][$kind] + $r['duplicates'][$kind] + $r['excluded'][$kind] + $r['corrected'][$kind] - $r['added'][$kind])
            ->toBe(originalUnits($test)[$kind]);
    }
}

it('keeps a left-out row as exported and counts it only in Original data', function () {
    $before = originalUnits($this);
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();

    $kept = DB::table('original_site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->first();
    expect($kept->licence_no)->toBe($this->row->licence_no)
        ->and($kept->units_ac)->toBe($this->row->units_ac)
        ->and(DB::table('site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->exists())->toBeFalse();

    confirmPending($this);
    $st = $this->getJson('/api/stats/overview?view=st')->json('data');
    $cleaned = $this->getJson('/api/stats/overview')->json('data');
    $duplicates = $this->getJson('/api/data-quality')->json('data.reconciliation.duplicates');

    expect($st['sites'])->toBe($this->pending->rows_read)
        ->and($st['sites'])->toBe($cleaned['sites'] + $duplicates['rows'] + 1)
        ->and($this->getJson('/api/data-quality')->json('data.reconciliation.excluded'))
        ->toBe(['rows' => 1, 'units_ac' => (int) $this->row->units_ac, 'units_dc' => (int) $this->row->units_dc]);
    expectReconciled($this);

    $q = urlencode($this->row->licence_no);
    expect(collect($this->getJson("/api/sites?per_page=100&view=st&q={$q}")->json('data'))->pluck('source_row'))->toContain(6)
        ->and(collect($this->getJson("/api/sites?per_page=100&q={$q}")->json('data'))->pluck('source_row'))->not->toContain(6);
});

it('counts a corrected row as exported in Original data and as corrected in Cleaned data', function () {
    confirmPending($this);
    $asExported = originalUnits($this);
    $cleanedBefore = $this->getJson('/api/stats/overview')->json('data');

    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    $this->pending = ImportBatch::find($edit);
    $row = DB::table('site_rows')->where('import_id', $edit)->where('source_row', 6)->first();
    $this->patchJson("/api/admin/imports/{$edit}/rows/6", ['units_ac' => $row->units_ac + 5])->assertOk();
    // A second correction keeps the row as first exported.
    $this->patchJson("/api/admin/imports/{$edit}/rows/6", ['units_ac' => $row->units_ac + 7])->assertOk();
    expect(DB::table('original_site_rows')->where('import_id', $edit)->where('source_row', 6)->value('units_ac'))->toBe($row->units_ac);
    confirmPending($this);

    expect(originalUnits($this))->toBe($asExported)
        ->and($this->getJson('/api/stats/overview')->json('data.units_ac'))->toBe($cleanedBefore['units_ac'] + 7)
        ->and($this->getJson('/api/data-quality')->json('data.reconciliation.corrected'))->toBe(['rows' => 1, 'units_ac' => -7, 'units_dc' => 0]);
    expectReconciled($this);
});

it('counts an exact duplicate with the exported values of the row it repeats', function () {
    $duplicateOf = (int) json_decode((string) DB::table('import_issues')->where('import_id', $this->pending->id)
        ->where('code', 'exact_duplicate')->value('context'), true)['duplicate_of_row'];
    confirmPending($this);
    $asExported = originalUnits($this);

    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    $this->pending = ImportBatch::find($edit);
    $units = DB::table('site_rows')->where('import_id', $edit)->where('source_row', $duplicateOf)->value('units_ac');
    $this->patchJson("/api/admin/imports/{$edit}/rows/{$duplicateOf}", ['units_ac' => $units + 3])->assertOk();
    confirmPending($this);

    expect(originalUnits($this))->toBe($asExported);
    expectReconciled($this);

    // Left out too: the row and its duplicate still count, as exported.
    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    $this->pending = ImportBatch::find($edit);
    $this->postJson("/api/admin/imports/{$edit}/rows/{$duplicateOf}/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    confirmPending($this);

    expect(originalUnits($this))->toBe($asExported);
    expectReconciled($this);
});

it('keeps the exported fingerprint when a corrected row is left out', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/6", ['units_ac' => $this->row->units_ac + 1])->assertOk();
    $fingerprint = json_decode((string) DB::table('import_issues')->where('import_id', $this->pending->id)
        ->where('source_row', 6)->where('code', 'manual_fix')->value('context'), true)['fingerprint'];
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();

    $excluded = json_decode((string) DB::table('import_issues')->where('import_id', $this->pending->id)
        ->where('source_row', 6)->where('code', 'row_excluded')->value('context'), true);
    expect($excluded['fingerprint'])->toBe($fingerprint)
        ->and(DB::table('original_site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->value('units_ac'))
        ->toBe($this->row->units_ac);
});

it('leaves a row an admin added out of Original data', function () {
    confirmPending($this);
    $asExported = $this->getJson('/api/stats/overview?view=st')->json('data');

    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    $this->pending = ImportBatch::find($edit);
    $this->postJson("/api/admin/imports/{$edit}/rows", [
        'licence_no' => 'LA 12/1/16/99 (D-EVCS)', 'holder_name' => 'NEW CHARGE SDN BHD', 'address' => 'Lot 1, Jalan Baru',
        'state' => 'SELANGOR', 'district' => 'PETALING', 'charger_spec' => '22kW AC : 2 unit', 'units_ac' => 2, 'units_dc' => 0,
        'capacity_kw' => 44, 'validity' => '1/3/2026 - 28/2/2036', 'reason' => 'Licence issued after the last export',
    ])->assertCreated();
    confirmPending($this);

    expect($this->getJson('/api/stats/overview?view=st')->json('data'))->toBe($asExported)
        ->and($this->getJson('/api/data-quality')->json('data.reconciliation.added'))->toBe(['rows' => 1, 'units_ac' => 2, 'units_dc' => 0]);
    expectReconciled($this);
});

it('copies kept rows into an edit of the live data and drops them with a discarded import', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    confirmPending($this);

    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    expect(DB::table('original_site_rows')->where('import_id', $edit)->where('source_row', 6)->exists())->toBeTrue();

    $this->postJson("/api/admin/imports/{$edit}/discard")->assertOk();
    expect(DB::table('original_site_rows')->where('import_id', $edit)->exists())->toBeFalse();
});

it('reads corrected and left-out rows again as exported from the kept file', function () {
    $other = ($this->exported)(7);
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/7", ['units_ac' => $other->units_ac + 4])->assertOk();
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    confirmPending($this);
    DB::table('original_site_rows')->delete(); // as before they were kept

    expect(OriginalRows::restoreMissing())->toBe(['restored' => 2, 'skipped' => 0]);
    $restored = DB::table('original_site_rows')->where('import_id', $this->pending->id)->get()->keyBy('source_row');
    expect($restored[6]->bays_total)->toBe($this->row->bays_total)
        ->and($restored[7]->units_ac)->toBe($other->units_ac);
    expectReconciled($this);

    expect(OriginalRows::restoreMissing())->toBe(['restored' => 0, 'skipped' => 0]);
});

it('restores with the artisan command', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    DB::table('original_site_rows')->delete();

    $this->artisan('evcs:restore-original-rows')->expectsOutputToContain('Restored 1 rows as exported')->assertSuccessful();
});
