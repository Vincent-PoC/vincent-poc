<?php

use App\Import\ExcludedRows;
use App\Import\LicenceImporter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// A row an admin leaves out is kept whole: "Cleaned data" leaves it out,
// "Original data" (view=st) counts it, as ST's own report does.
beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->pending = app(LicenceImporter::class)->stage(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', 'evcs-fixture.xlsx');
    $this->row = DB::table('site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->first();
});

function confirmPending(object $test): void
{
    $test->postJson("/api/admin/imports/{$test->pending->id}/confirm")->assertOk();
}

it('keeps a left-out row whole and counts it only in Original data', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();

    $kept = DB::table('excluded_site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->first();
    expect($kept)->not->toBeNull()
        ->and($kept->licence_no)->toBe($this->row->licence_no)
        ->and($kept->units_ac)->toBe($this->row->units_ac)
        ->and(DB::table('site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->exists())->toBeFalse();

    confirmPending($this);
    $st = $this->getJson('/api/stats/overview?view=st')->assertOk()->json('data');
    $cleaned = $this->getJson('/api/stats/overview')->assertOk()->json('data');
    $duplicates = $this->getJson('/api/data-quality')->json('data.reconciliation.duplicates');

    expect($st['sites'])->toBe($this->pending->rows_read)
        ->and($st['sites'])->toBe($cleaned['sites'] + $duplicates['rows'] + 1)
        ->and($st['units'])->toBe($cleaned['units'] + $duplicates['units_ac'] + $duplicates['units_dc'] + $this->row->units_ac + $this->row->units_dc);

    expect($this->getJson('/api/data-quality')->json('data.reconciliation.excluded'))
        ->toBe(['rows' => 1, 'units_ac' => (int) $this->row->units_ac, 'units_dc' => (int) $this->row->units_dc]);

    $listed = collect($this->getJson('/api/sites?per_page=100&view=st&q='.urlencode($this->row->licence_no))->assertOk()->json('data'));
    expect($listed->pluck('source_row'))->toContain(6);
    expect(collect($this->getJson('/api/sites?per_page=100&q='.urlencode($this->row->licence_no))->json('data'))->pluck('source_row'))->not->toContain(6);
});

it('copies left-out rows into an edit of the live data and drops them with a discarded import', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    confirmPending($this);

    $edit = $this->postJson('/api/admin/imports/edit')->assertSuccessful()->json('data.id');
    expect(DB::table('excluded_site_rows')->where('import_id', $edit)->where('source_row', 6)->exists())->toBeTrue();

    $this->postJson("/api/admin/imports/{$edit}/discard")->assertOk();
    expect(DB::table('excluded_site_rows')->where('import_id', $edit)->exists())->toBeFalse();
});

it('reads rows left out before they were kept again from the kept file', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    confirmPending($this);
    DB::table('excluded_site_rows')->delete(); // as before this change

    expect(ExcludedRows::restoreMissing())->toBe(['restored' => 1, 'skipped' => 0]);
    $restored = DB::table('excluded_site_rows')->where('import_id', $this->pending->id)->where('source_row', 6)->first();
    expect($restored->licence_no)->toBe($this->row->licence_no)
        ->and($restored->units_ac)->toBe($this->row->units_ac)
        ->and($restored->bays_total)->toBe($this->row->bays_total);

    expect(ExcludedRows::restoreMissing())->toBe(['restored' => 0, 'skipped' => 0]);
});

it('restores with the artisan command', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Lesen Expired'])->assertOk();
    DB::table('excluded_site_rows')->delete();

    $this->artisan('evcs:restore-excluded-rows')->expectsOutputToContain('Restored 1 left-out rows')->assertSuccessful();
});
