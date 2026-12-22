<?php

use App\Models\ImportBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Issue counts of tests/Fixtures/evcs-fixture.xlsx, as asserted in ImportCommandTest.

describe('with an import', function () {
    beforeEach(function () {
        $this->batch = importFixture();
    });

    it('returns the health score and the rows per rule', function () {
        $response = $this->getJson('/api/data-quality')->assertOk();

        expect($response->json('data.health_score'))->toEqual(50.0)
            ->and($response->json('data.rows_read'))->toBe(16)
            ->and($response->json('data.rows_imported'))->toBe(15)
            ->and(array_column($response->json('data.rules'), 'rows', 'code'))->toBe([
                'duplicate_licence' => 2,
                'exact_duplicate' => 1,
                'spec_unparsed' => 2,
                'kw_mismatch' => 1,
                'validity_format_fixed' => 2,
                'date_invalid' => 2,
                'licence_prefix_fixed' => 2,
                'name_alias_applied' => 1,
                'manual_fix' => 0,
                'row_excluded' => 0,
                'row_added' => 0,
            ])
            ->and(array_column($response->json('data.rules'), 'kind', 'code'))->toMatchArray([
                'duplicate_licence' => 'flagged',
                'licence_prefix_fixed' => 'fixed',
            ])
            ->and($response->json('data.rules.0.description'))->toBeString()->not->toBeEmpty()
            ->and($response->json('meta.import_id'))->toBe($this->batch->id);
    });

    it('reconciles the totals with the source: imported units plus the duplicates left out', function () {
        $data = $this->getJson('/api/data-quality')->assertOk()->json('data.reconciliation');
        $first = DB::table('import_issues')->where('import_id', $this->batch->id)->where('code', 'exact_duplicate')->value('context');
        $original = DB::table('site_rows')->where('import_id', $this->batch->id)
            ->where('source_row', json_decode($first, true)['duplicate_of_row'])->first();

        expect($data['imported'])->toBe([
            'units_ac' => (int) DB::table('sites')->sum('units_ac'),
            'units_dc' => (int) DB::table('sites')->sum('units_dc'),
        ])
            ->and($data['duplicates'])->toBe([
                'rows' => 1,
                'units_ac' => (int) $original->units_ac,
                'units_dc' => (int) $original->units_dc,
            ])
            ->and($data['excluded'])->toBe(['rows' => 0, 'units_ac' => 0, 'units_dc' => 0]);
    });

    it('lists every issue in source row order', function () {
        $response = $this->getJson('/api/data-quality/issues?per_page=100')->assertOk();

        $rows = $response->json('data.*.source_row');
        $sorted = $rows;
        sort($sorted);

        // 13 rows touched; row 15 has two name_alias_applied issues (holder and district).
        expect($response->json('meta.total'))->toBe(14)
            ->and($rows)->toBe($sorted)
            ->and($response->json('data.0'))->toHaveKeys(['id', 'source_row', 'code', 'message', 'context', 'site']);
    });

    it('filters by code and attaches the site', function () {
        $data = $this->getJson('/api/data-quality/issues?code=duplicate_licence')->assertOk()->json('data');

        expect(array_column($data, 'source_row'))->toBe([4, 5])
            ->and($data[0]['site'])->toMatchArray(['licence_no' => 'LA 12/1/16/2 (D-EVCS)', 'state' => 'KUALA LUMPUR']);
    });

    it('has no site for an exact duplicate, which is not imported', function () {
        $data = $this->getJson('/api/data-quality/issues?code=exact_duplicate')->assertOk()->json('data');

        expect($data)->toHaveCount(1)
            ->and($data[0]['source_row'])->toBe(3)
            ->and($data[0]['site'])->toBeNull();
    });

    it('rejects an unknown code', function () {
        $this->getJson('/api/data-quality/issues?code=bogus')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->getJson('/api/data-quality/issues?per_page=0')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    });
});

describe('before the first import', function () {
    it('returns no score and no issues', function () {
        ImportBatch::create(['filename' => 'bad.xlsx', 'status' => ImportBatch::STATUS_FAILED, 'started_at' => now()]);

        $this->getJson('/api/data-quality')->assertOk()
            ->assertJsonPath('data.health_score', null)
            ->assertJsonPath('data.rows_read', 0)
            ->assertJsonPath('data.reconciliation.duplicates.rows', 0)
            ->assertJsonCount(11, 'data.rules')
            ->assertJsonPath('data.rules.0.rows', 0);

        $this->getJson('/api/data-quality/issues')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    });
});
