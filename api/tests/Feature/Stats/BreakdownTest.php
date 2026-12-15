<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

// The breakdown must agree with the fixed Overview endpoints over the same
// fixture (tests/Fixtures/evcs-fixture.xlsx): same KPI rules, other grouping.

function breakdown(string $query): TestResponse
{
    return test()->getJson("/api/stats/breakdown?{$query}");
}

describe('with an import', function () {
    beforeEach(function () {
        importFixture();
    });

    it('groups units by state like the states endpoint', function () {
        $states = collect($this->getJson('/api/stats/states')->json('data'))->pluck('units', 'state')->all();

        $response = breakdown('by=state')->assertOk()
            ->assertHeader('Cache-Control', 'max-age=300, public')
            ->assertJsonPath('data.by', 'state')
            ->assertJsonPath('data.measure', 'units')
            ->assertJsonPath('data.other', null)
            ->assertJsonPath('data.total', 29)
            ->assertJsonStructure(['data' => ['rows' => [['key', 'label', 'value']]], 'meta' => ['import_id']]);

        expect(collect($response->json('data.rows'))->pluck('value', 'key')->all())->toEqual($states);
    });

    it('groups bays by state like the states endpoint', function (string $measure) {
        $states = collect($this->getJson('/api/stats/states')->json('data'))->pluck($measure, 'state')->all();
        $rows = breakdown("by=state&measure={$measure}")->assertOk()->json('data.rows');

        expect(collect($rows)->pluck('value', 'key')->all())->toEqual($states);
    })->with(['bays', 'bays_ac', 'bays_dc']);

    it('uses the capacity column for installed MW', function () {
        breakdown('by=state&measure=installed_mw')->assertOk()->assertJsonPath('data.total', 1.23);
    });

    it('ranks licence holders and sums the rest into Other', function () {
        $response = breakdown('by=holder&measure=sites&limit=5')->assertOk();

        $rows = collect($response->json('data.rows'));
        expect($rows)->toHaveCount(5)
            ->and($response->json('data.other.groups'))->toBe(2) // 7 holders in the fixture
            ->and($rows->sum('value') + $response->json('data.other.value'))->toEqual(15)
            ->and($rows->pluck('value')->all())->toBe($rows->pluck('value')->sortDesc()->values()->all());
    });

    it('labels districts with their state unless one state is chosen', function () {
        $all = breakdown('by=district')->assertOk()->json('data.rows.*.label');
        expect(collect($all)->every(fn (string $l) => str_ends_with($l, ')')))->toBeTrue();

        $selangor = breakdown('by=district&state=selangor')->assertOk();
        expect(collect($selangor->json('data.rows.*.label'))->contains(fn (string $l) => str_contains($l, '(')))->toBeFalse()
            ->and($selangor->json('data.total'))->toEqual(collect($this->getJson('/api/stats/states')->json('data'))->firstWhere('state', 'SELANGOR')['units']);
    });

    it('groups units by power band from the parsed spec, like the power-bands endpoint', function () {
        $bands = $this->getJson('/api/stats/power-bands')->json('data');

        $response = breakdown('by=band')->assertOk();
        expect($response->json('data.rows.*.key'))->toBe(array_column($bands['bands'], 'key'))
            ->and($response->json('data.total'))->toEqual($bands['banded_units']);

        // AC or DC units: only that type's bands.
        $dc = breakdown('by=band&measure=units_dc')->assertOk();
        expect(collect($dc->json('data.rows.*.label'))->every(fn (string $l) => str_starts_with($l, 'DC ')))->toBeTrue();
    });

    it('refuses band groupings that are not units', function (string $measure) {
        breakdown("by=band&measure={$measure}")->assertUnprocessable()->assertJsonValidationErrors('measure');
    })->with(['sites', 'licences', 'installed_mw', 'bays', 'bays_ac', 'bays_dc']);

    it('lists months in order with empty months filled in, without invalid dates', function () {
        $trend = $this->getJson('/api/stats/trend')->json('data');

        $response = breakdown('by=month&measure=sites')->assertOk();
        expect($response->json('data.rows.*.key'))->toBe(array_column($trend, 'month'))
            ->and($response->json('data.rows.*.value'))->toEqual(array_column($trend, 'sites'));
    });

    it('filters by state and by power band', function () {
        $johor = breakdown('by=holder&state=JOHOR')->assertOk();
        expect($johor->json('data.total'))->toEqual(4);

        $fast = breakdown('by=state&measure=sites&band=dc_over_180')->assertOk();
        expect($fast->json('data.total'))->toBeLessThan(15)->toBeGreaterThan(0);
    });

    it('validates the query', function (string $query, string $field) {
        breakdown($query)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'no dimension' => ['measure=units', 'by'],
        'unknown dimension' => ['by=address', 'by'],
        'unknown measure' => ['by=state&measure=parking', 'measure'],
        'unknown band' => ['by=state&band=ac_1000', 'band'],
        'limit too large' => ['by=holder&limit=500', 'limit'],
    ]);
});

describe('before the first import', function () {
    it('returns no rows', function () {
        breakdown('by=state')->assertOk()
            ->assertJsonPath('data.rows', [])
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('meta.import_id', null);
    });
});
