<?php

use App\Cleaning\SiteRecord;
use App\Models\ImportBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

/**
 * A source row as the importer builds it, with clean defaults.
 *
 * @param  array<string, string>  $raw  English column keys to override
 */
function siteRecord(array $raw = [], int $sourceRow = 2): SiteRecord
{
    return new SiteRecord($sourceRow, array_merge([
        'source_no' => '1',
        'licence_no' => 'LA 12/1/16/1 (D-EVCS)',
        'holder_name' => 'EV CONNECTION SDN BHD',
        'address' => 'NO.1, JALAN SS 8/6, 47300 PETALING JAYA',
        'state' => 'SELANGOR',
        'district' => 'PETALING JAYA',
        'charger_spec' => "360kW DC : 1 unit\n22kW AC : 2 unit",
        'units_total' => '3',
        'units_dc' => '1',
        'units_ac' => '2',
        'capacity_kw' => '404',
        'validity' => '28/10/2022 - 27/10/2032',
        'bays_total' => '4',
        'bays_ac' => '2',
        'bays_dc' => '2',
    ], $raw));
}

/**
 * Inserts an import batch and minimal site rows for the SQL-based rules.
 *
 * @param  list<array<string, mixed>>  $sites  overrides per site (licence_no, holder_name, ...)
 */
function seedSites(array $sites): ImportBatch
{
    $batch = ImportBatch::create(['filename' => 'test.xlsx', 'status' => ImportBatch::STATUS_RUNNING, 'started_at' => now()]);

    foreach ($sites as $i => $site) {
        DB::table('site_rows')->insert(array_merge([
            'import_id' => $batch->id,
            'source_row' => $i + 2,
            'source_no' => (string) ($i + 1),
            'licence_no' => 'LA 12/1/16/'.($i + 1).' (D-EVCS)',
            'licence_no_raw' => 'LA 12/1/16/'.($i + 1).' (D-EVCS)',
            'holder_name' => 'EV CONNECTION SDN BHD',
            'holder_name_raw' => 'EV CONNECTION SDN BHD',
            'address' => 'ADDRESS',
            'state' => 'SELANGOR',
            'district' => 'PETALING JAYA',
            'district_raw' => 'PETALING JAYA',
            'charger_spec' => '22kW AC : 1 unit',
            'chargers' => '[]',
            'spec_parsed' => false,
            'units_total' => 1,
            'units_ac' => 1,
            'units_dc' => 0,
            'capacity_kw' => 22,
            'validity_raw' => '1/1/2024 - 31/12/2033',
            'bays_total' => 1,
            'bays_ac' => 1,
            'bays_dc' => 0,
        ], $site));
    }

    return $batch;
}

/**
 * Runs the real import on tests/Fixtures/evcs-fixture.xlsx.
 */
function importFixture(): ImportBatch
{
    test()->artisan('evcs:import', ['path' => __DIR__.'/Fixtures/evcs-fixture.xlsx'])->assertSuccessful();

    return ImportBatch::latest('id')->firstOrFail();
}
