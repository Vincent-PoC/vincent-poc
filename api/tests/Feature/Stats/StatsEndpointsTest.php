<?php

use App\Models\ImportBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Expected values are worked out by hand from tests/Fixtures/evcs-fixture.xlsx
// (15 sites after the exact duplicate; see make-evcs-fixture.php).

describe('with an import', function () {
    beforeEach(function () {
        $this->batch = importFixture();
    });

    it('returns the headline KPIs', function () {
        $this->getJson('/api/stats/overview')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'sites' => 15,
                    'licences' => 14,
                    'units' => 29,
                    'units_ac' => 23,
                    'units_dc' => 6,
                    'dc_share_pct' => 20.7,
                    'bays' => 30,
                    'bays_ac' => 23,
                    'bays_dc' => 7,
                    'installed_mw' => 1.23,
                    'holders' => 7,
                    'states' => 9,
                ],
                'meta' => [
                    'import_id' => $this->batch->id,
                    'imported_at' => $this->batch->finished_at->toIso8601String(),
                    'states_not_covered' => ['SABAH', 'SARAWAK'],
                    'view' => 'cleaned',
                ],
            ]);
    });

    it('returns per-state totals, largest first, without Sabah and Sarawak rows', function () {
        $response = $this->getJson('/api/stats/states')->assertOk();

        expect($response->json('data.*.state'))->toBe([
            'KUALA LUMPUR', 'JOHOR', 'PULAU PINANG', 'SELANGOR', 'MELAKA',
            'NEGERI SEMBILAN', 'KEDAH', 'PAHANG', 'PERAK',
        ])
            ->and($response->json('data.0'))->toBe([
                'state' => 'KUALA LUMPUR',
                'sites' => 4,
                'licences' => 4,
                'units' => 11,
                'units_ac' => 7,
                'units_dc' => 4,
                'dc_share_pct' => 36.4,
                'bays' => 11,
                'bays_ac' => 7,
                'bays_dc' => 4,
                'installed_mw' => 0.36,
            ])
            ->and($response->json('meta.states_not_covered'))->toBe(['SABAH', 'SARAWAK']);
    });

    it('ranks operators by units with the rest as others', function () {
        $data = $this->getJson('/api/stats/operators?limit=3')->assertOk()->json('data');

        expect($data['by'])->toBe('units')
            ->and($data['total'])->toBe(29)
            ->and(array_column($data['top'], 'holder_name'))->toBe([
                'EV CONNECTION SDN BHD', 'TESLA SDN BHD', 'HANDAL GREEN MOBILITY SDN BHD',
            ])
            ->and($data['top'][0])->toBe([
                'holder_name' => 'EV CONNECTION SDN BHD',
                'sites' => 3,
                'units' => 8,
                'units_ac' => 6,
                'units_dc' => 2,
                'installed_kw' => 500,
                'share_pct' => 27.6,
            ])
            ->and($data['others'])->toBe([
                'holders' => 4,
                'sites' => 6,
                'units' => 8,
                'units_ac' => 6,
                'units_dc' => 2,
                'installed_kw' => 367,
                'share_pct' => 27.6,
            ]);
    });

    it('ranks operators by installed kW', function () {
        $data = $this->getJson('/api/stats/operators?by=kw&limit=2')->assertOk()->json('data');

        expect($data['by'])->toBe('kw')
            ->and($data['total'])->toBe(1229)
            ->and(array_column($data['top'], 'holder_name'))->toBe(['EV CONNECTION SDN BHD', 'KINETA SDN BHD'])
            ->and(array_column($data['top'], 'share_pct'))->toBe([40.7, 20.6]);
    });

    it('rejects invalid operator parameters', function (string $query) {
        $this->getJson("/api/stats/operators?{$query}")->assertUnprocessable();
    })->with(['by=sites', 'limit=0', 'limit=51', 'limit=abc']);

    it('counts units per power band and keeps spec_unparsed rows out', function () {
        $data = $this->getJson('/api/stats/power-bands')->assertOk()->json('data');

        expect(array_column($data['bands'], 'units', 'key'))->toBe([
            'ac_up_to_7_4' => 4,
            'ac_11' => 5,
            'ac_22' => 9,
            'ac_over_22' => 0,
            'dc_under_50' => 0,
            'dc_50_89' => 3,
            'dc_90_180' => 0,
            'dc_over_180' => 1,
        ])
            ->and($data['bands'][2])->toBe(['key' => 'ac_22', 'type' => 'AC', 'label' => '22 kW', 'units' => 9, 'share_pct' => 40.9])
            ->and($data['banded_units'])->toBe(22)
            // Rows 6 and 7 (spec_unparsed): 5 + 2 units. Banded + unbanded = all units.
            ->and($data['unbanded_units'])->toBe(7);
    });

    it('returns new licences per month with empty months filled and invalid dates left out', function () {
        $data = $this->getJson('/api/stats/trend')->assertOk()->json('data');

        expect($data)->toHaveCount(45)
            ->and($data[0])->toBe(['month' => '2022-10', 'sites' => 1, 'units' => 3])
            ->and($data[1])->toBe(['month' => '2022-11', 'sites' => 0, 'units' => 0])
            ->and(end($data))->toBe(['month' => '2026-06', 'sites' => 1, 'units' => 1])
            // 15 sites minus the 2 flagged date_invalid.
            ->and(array_sum(array_column($data, 'sites')))->toBe(13);
    });

    it('serves cached results until the next import', function () {
        $this->getJson('/api/stats/overview')->assertJsonPath('data.sites', 15);

        DB::table('sites')->where('source_row', 2)->delete();
        $this->getJson('/api/stats/overview')->assertJsonPath('data.sites', 15);

        importFixture();
        $this->getJson('/api/stats/overview')->assertJsonPath('data.sites', 15)
            ->assertJsonPath('meta.import_id', ImportBatch::latest('id')->value('id'));
    });
});

describe('public access and caching headers', function () {
    it('needs no authentication and is cacheable by browsers', function (string $uri) {
        $response = $this->getJson($uri)->assertOk();

        expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300')
            ->and($response->headers->get('ETag'))->not->toBeNull()
            ->and($response->headers->get('X-RateLimit-Limit'))->toBe('120')
            ->and($response->headers->has('Set-Cookie'))->toBeFalse();
    })->with([
        '/api/stats/overview',
        '/api/stats/states',
        '/api/stats/operators',
        '/api/stats/power-bands',
        '/api/stats/trend',
    ]);
});

describe('before the first import', function () {
    it('returns zeros and empty lists', function () {
        $this->getJson('/api/stats/overview')
            ->assertOk()
            ->assertJsonPath('data.sites', 0)
            ->assertJsonPath('data.units', 0)
            ->assertJsonPath('data.dc_share_pct', 0)
            ->assertJsonPath('meta.import_id', null);

        $this->getJson('/api/stats/states')->assertOk()->assertExactJson([
            'data' => [],
            'meta' => ['import_id' => null, 'imported_at' => null, 'states_not_covered' => ['SABAH', 'SARAWAK'], 'view' => 'cleaned'],
        ]);
        $this->getJson('/api/stats/operators')->assertOk()->assertJsonPath('data.top', [])->assertJsonPath('data.others.holders', 0);
        $this->getJson('/api/stats/power-bands')->assertOk()->assertJsonPath('data.banded_units', 0)->assertJsonCount(8, 'data.bands');
        $this->getJson('/api/stats/trend')->assertOk()->assertJsonPath('data', []);
    });

    it('ignores failed imports', function () {
        ImportBatch::create(['filename' => 'bad.xlsx', 'status' => ImportBatch::STATUS_FAILED, 'started_at' => now()]);

        $this->getJson('/api/stats/overview')->assertOk()->assertJsonPath('meta.import_id', null);
    });
});
