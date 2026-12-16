<?php

use App\Audit\AuditAction;
use App\Import\LicenceImporter;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->pending = app(LicenceImporter::class)->stage(__DIR__.'/../../Fixtures/evcs-fixture.xlsx', 'evcs-fixture.xlsx');
    $this->actingAs($this->admin, 'sanctum');
});

/** @return list<string> */
function rowCodes(ImportBatch $batch, int $sourceRow): array
{
    return DB::table('import_issues')->where('import_id', $batch->id)->where('source_row', $sourceRow)->orderBy('code')->pluck('code')->all();
}

function siteRow(ImportBatch $batch, int $sourceRow): ?object
{
    return DB::table('site_rows')->where('import_id', $batch->id)->where('source_row', $sourceRow)->first();
}

it('lists the rows that still have a flagged issue, with the values an admin can correct', function () {
    // Not row 3: an exact duplicate was already left out, there is nothing to correct.
    $response = $this->getJson("/api/admin/imports/{$this->pending->id}/rows")->assertOk()
        ->assertJsonPath('meta.editable', true)
        ->assertJsonPath('meta.total', 7);

    expect(collect($response->json('data'))->pluck('source_row')->all())->toBe([4, 5, 6, 7, 8, 11, 12]);
    $row = collect($response->json('data'))->firstWhere('source_row', 8);
    expect($row['values'])->toMatchArray(['capacity_kw' => '220', 'charger_spec' => '22kW AC : 1 unit', 'units_ac' => '1'])
        ->and($row['issues'][0]['code'])->toBe('kw_mismatch')
        ->and($row['site']['capacity_kw'])->toEqual(220);
});

it('lists every row of the import with show=all, issues or not', function () {
    $total = DB::table('site_rows')->where('import_id', $this->pending->id)->count();
    $response = $this->getJson("/api/admin/imports/{$this->pending->id}/rows?show=all")->assertOk()
        ->assertJsonPath('meta.show', 'all')
        ->assertJsonPath('meta.total', $total);

    expect($total)->toBeGreaterThan(7)
        ->and($response->json('data.0.values'))->not->toBeNull();
    // A code still filters; an unknown show is refused.
    $this->getJson("/api/admin/imports/{$this->pending->id}/rows?show=all&code=date_invalid")->assertOk()
        ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.show', 'flagged');
    $this->getJson("/api/admin/imports/{$this->pending->id}/rows?show=some")->assertUnprocessable();
});

it('filters the rows by issue code', function () {
    $this->getJson("/api/admin/imports/{$this->pending->id}/rows?code=date_invalid")->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.source_row', 11);
    $this->getJson("/api/admin/imports/{$this->pending->id}/rows?code=nonsense")->assertUnprocessable();
});

it('corrects a row: the rules run again and the import is recounted', function () {
    $before = $this->pending->health_score;

    $response = $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 22])->assertOk()
        ->assertJsonPath('data.changes.capacity_kw', ['from' => '220', 'to' => '22'])
        ->assertJsonPath('data.import.issue_counts.kw_mismatch', 0)
        ->assertJsonPath('data.import.issue_counts.manual_fix', 1);

    expect($response->json('data.import.health_score'))->toBeGreaterThan($before)
        ->and(rowCodes($this->pending, 8))->toBe(['manual_fix'])
        ->and((float) siteRow($this->pending, 8)->capacity_kw)->toEqual(22.0)
        ->and($response->json('data.import.comparison'))->not->toBeNull();

    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::ImportRowEdited)
        ->and($log->target)->toBe("import #{$this->pending->id} row 8")
        ->and($log->details['changes'])->toEqual(['capacity_kw' => ['from' => '220', 'to' => '22']]);
});

it('reads a corrected validity period again', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/12", ['validity' => '8/9/2026 - 7/9/2036'])->assertOk();

    expect(rowCodes($this->pending, 12))->toBe(['manual_fix'])
        ->and(siteRow($this->pending, 12)->valid_to)->toBe('2036-09-07');
});

it('clears a shared licence number on both rows when one is corrected', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/5", ['licence_no' => 'LA 12/1/16/99 (D-EVCS)'])->assertOk()
        ->assertJsonPath('data.import.issue_counts.duplicate_licence', 0);

    expect(rowCodes($this->pending, 4))->toBe([])
        ->and(siteRow($this->pending, 5)->licence_no)->toBe('LA 12/1/16/99 (D-EVCS)');
});

it('keeps the unit total in step with corrected AC and DC columns', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/7", ['units_ac' => 2, 'units_dc' => 0])->assertOk();

    $row = siteRow($this->pending, 7);
    expect(rowCodes($this->pending, 7))->toBe(['manual_fix'])
        ->and([(int) $row->units_ac, (int) $row->units_dc, (int) $row->units_total])->toBe([2, 0, 2]);
});

it('keeps the holder name merge of other rows', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 22])->assertOk();

    expect(rowCodes($this->pending, 15))->toBe(['name_alias_applied', 'name_alias_applied'])
        ->and(siteRow($this->pending, 15)->holder_name)->toBe('EV CONNECTION SDN BHD');
});

it('keeps the first value of a field corrected twice', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 30])->assertOk();
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 22])->assertOk();

    $context = json_decode(DB::table('import_issues')->where('import_id', $this->pending->id)->where('code', 'manual_fix')->sole()->context, true);
    expect($context['fields']['capacity_kw'])->toEqual(['from' => '220', 'to' => '22']);
});

it('records nothing when nothing changed', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 220])->assertOk()
        ->assertJsonPath('data.changes', []);

    expect(AuditLog::count())->toBe(0)
        ->and(rowCodes($this->pending, 8))->toBe(['kw_mismatch']);
});

it('leaves a row out with a reason', function () {
    $rowsBefore = $this->pending->rows_imported;

    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'Test site, not a real licence'])->assertOk()
        ->assertJsonPath('data.import.rows_imported', $rowsBefore - 1)
        ->assertJsonPath('data.import.issue_counts.row_excluded', 1)
        ->assertJsonPath('data.import.issue_counts.spec_unparsed', 1);

    expect(siteRow($this->pending, 6))->toBeNull()
        ->and(rowCodes($this->pending, 6))->toBe(['row_excluded']);
    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::ImportRowExcluded)
        ->and($log->details)->toMatchArray(['reason' => 'Test site, not a real licence', 'licence_no' => 'LA 12/1/16/3 (D-EVCS)', 'units' => 5]);

    $this->getJson("/api/admin/imports/{$this->pending->id}/rows?code=row_excluded")->assertOk()
        ->assertJsonPath('data.0.site', null)
        ->assertJsonPath('data.0.values', null);
});

it('needs a reason to leave a row out', function () {
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", [])->assertUnprocessable();
});

it('rejects bad values', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['units_ac' => -1, 'licence_no' => ''])->assertUnprocessable()
        ->assertJsonValidationErrors(['units_ac', 'licence_no']);
});

it('answers 404 for a row that is not in the import', function () {
    // Row 3 was an exact duplicate and never stored.
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/3", ['capacity_kw' => 1])->assertNotFound();
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/999/exclude", ['reason' => 'gone'])->assertNotFound();
});

it('changes rows of a pending import only', function () {
    $live = app(LicenceImporter::class)->confirm($this->pending);

    $this->patchJson("/api/admin/imports/{$live->id}/rows/8", ['capacity_kw' => 22])->assertConflict();
    $this->postJson("/api/admin/imports/{$live->id}/rows/6/exclude", ['reason' => 'too late'])->assertConflict();
    $this->getJson("/api/admin/imports/{$live->id}/rows")->assertOk()->assertJsonPath('meta.editable', false);
});

it('carries the corrections into the live data when the import is confirmed', function () {
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 22])->assertOk();
    $this->postJson("/api/admin/imports/{$this->pending->id}/confirm")->assertOk();

    $this->getJson('/api/data-quality')->assertOk();
    expect((float) DB::table('sites')->where('source_row', 8)->value('capacity_kw'))->toEqual(22.0);
});

it('needs an admin session', function () {
    app('auth')->forgetGuards();
    $this->getJson("/api/admin/imports/{$this->pending->id}/rows")->assertUnauthorized();
    $this->patchJson("/api/admin/imports/{$this->pending->id}/rows/8", ['capacity_kw' => 22])->assertUnauthorized();
    $this->postJson("/api/admin/imports/{$this->pending->id}/rows/6/exclude", ['reason' => 'x x x'])->assertUnauthorized();
});
