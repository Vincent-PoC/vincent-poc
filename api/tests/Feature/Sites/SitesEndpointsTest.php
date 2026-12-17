<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Expected values come from tests/Fixtures/make-evcs-fixture.php: 15 sites
// (source rows 2 and 4-17; row 3 is an exact duplicate and is not imported).

describe('with an import', function () {
    beforeEach(function () {
        $this->batch = importFixture();
    });

    it('lists sites in source order with paging meta', function () {
        $response = $this->getJson('/api/sites?per_page=5&page=3')->assertOk();

        expect($response->json('data.*.source_row'))->toBe([13, 14, 15, 16, 17])
            ->and($response->json('meta'))->toBe([
                'import_id' => $this->batch->id,
                'imported_at' => $this->batch->finished_at->toIso8601String(),
                'states_not_covered' => ['SABAH', 'SARAWAK'],
                'view' => 'cleaned',
                'current_page' => 3,
                'per_page' => 5,
                'total' => 15,
                'last_page' => 3,
            ]);
    });

    it('returns the cleaned site fields and its flags', function () {
        $data = $this->getJson('/api/sites?per_page=3')->assertOk()->json('data');

        expect($data[0])->toBe([
            'id' => $data[0]['id'],
            'source_row' => 2,
            'licence_no' => 'LA 12/1/16/1 (D-EVCS)',
            'holder_name' => 'EV CONNECTION SDN BHD',
            'address' => 'NO.1, JALAN SS 8/6, 47300 PETALING JAYA',
            'state' => 'SELANGOR',
            'district' => 'PETALING JAYA',
            'charger_spec' => "360kW DC : 1 unit\n22kW AC : 2 unit",
            'units' => 3,
            'units_ac' => 2,
            'units_dc' => 1,
            'capacity_kw' => 404, // JSON has no float type for whole numbers
            'valid_from' => '2022-10-28',
            'valid_to' => '2032-10-27',
            'bays_total' => 4,
            'bays_ac' => 2,
            'bays_dc' => 2,
            'flags' => [],
        ])
            ->and($data[1]['flags'])->toBe(['duplicate_licence']);
    });

    it('filters by state and district, ignoring case', function () {
        expect($this->getJson('/api/sites?state=johor')->json('data.*.source_row'))->toBe([8, 9, 10])
            ->and($this->getJson('/api/sites?district=Kuala%20Lumpur')->json('data.*.source_row'))->toBe([4, 6, 7, 16]);
    });

    it('filters by merged holder name', function () {
        // Row 15 was spelled "EV CONNECTION SDN. BHD." in the source.
        expect($this->getJson('/api/sites?holder=EV%20CONNECTION%20SDN%20BHD')->json('data.*.source_row'))->toBe([2, 15, 16]);
    });

    it('filters by power band', function () {
        expect($this->getJson('/api/sites?band=dc_over_180')->json('data.*.source_row'))->toBe([2])
            ->and($this->getJson('/api/sites?band=ac_up_to_7_4')->json('data.*.source_row'))->toBe([5, 15]);
    });

    it('searches every word across licence, holder, address and district', function () {
        expect($this->getJson('/api/sites?q=jalan%20johor')->json('data.*.source_row'))->toBe([8, 9])
            ->and($this->getJson('/api/sites?q=12%2F1%2F16%2F1234')->json('data.*.source_row'))->toBe([17])
            // % and _ are matched literally, not as wildcards.
            ->and($this->getJson('/api/sites?q=%25')->json('meta.total'))->toBe(0);
    });

    it('sorts by units, largest first, ties in source order', function () {
        expect($this->getJson('/api/sites?sort=units&dir=desc&per_page=3')->json('data.*.source_row'))->toBe([6, 2, 16]);
    });

    it('rejects invalid parameters', function (string $query, string $field) {
        $this->getJson("/api/sites?{$query}")->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        ['band=ac_999', 'band'],
        ['sort=address', 'sort'],
        ['dir=up', 'dir'],
        ['per_page=101', 'per_page'],
        ['page=0', 'page'],
    ]);

    it('returns the filter options', function () {
        $data = $this->getJson('/api/sites/filters')->assertOk()->json('data');

        expect($data['states'])->toHaveCount(9)->toContain('JOHOR')
            ->and($data['districts'])->toContain(['state' => 'JOHOR', 'district' => 'SKUDAI'])
            ->and($data['holders'])->toHaveCount(7)
            ->toContain(['holder_name' => 'EV CONNECTION SDN BHD', 'sites' => 3])
            ->and($data['bands'])->toHaveCount(8)
            ->and($data['bands'][0])->toBe(['key' => 'ac_up_to_7_4', 'type' => 'AC', 'label' => $data['bands'][0]['label']]);
    });

    it('exports the filtered sites as CSV', function () {
        $response = $this->get('/api/sites/export?state=JOHOR')->assertOk();

        expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
            ->and($response->headers->get('Content-Disposition'))->toContain('evcs-sites-'.now()->format('Ymd').'.csv');

        $csv = $response->streamedContent();
        $lines = array_map(str_getcsv(...), explode("\n", trim(substr($csv, 3))));

        expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
            ->and($lines[0][0])->toBe('source_row')
            ->and(end($lines[0]))->toBe('flags')
            ->and(array_column(array_slice($lines, 1), 0))->toBe(['8', '9', '10'])
            ->and(end($lines[1]))->toBe('kw_mismatch');
    });

    it('neutralises spreadsheet formulas in the CSV', function () {
        DB::table('sites')->where('source_row', 17)->update(['holder_name' => '=HYPERLINK("http://x")']);

        $csv = $this->get('/api/sites/export?q=1234')->assertOk()->streamedContent();

        expect($csv)->toContain('"\'=HYPERLINK(""http://x"")"');
    });
});

describe('before the first import', function () {
    it('returns empty lists', function () {
        $this->getJson('/api/sites')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.import_id', null);

        $this->getJson('/api/sites/filters')->assertOk()
            ->assertJsonPath('data.states', [])
            ->assertJsonCount(8, 'data.bands');

        expect(trim(substr($this->get('/api/sites/export')->assertOk()->streamedContent(), 3)))
            ->toStartWith('source_row,')->not->toContain("\n");
    });
});
