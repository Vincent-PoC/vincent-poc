<?php

use App\Import\ImportComparison;
use App\Models\ImportBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @param  list<array<string, mixed>>  $sites
 */
function batchWith(array $sites, float $health): ImportBatch
{
    $batch = seedSites($sites);
    $batch->update(['health_score' => $health]);

    return $batch->refresh();
}

it('has no warnings when the new file matches the live data', function () {
    $sites = [['state' => 'JOHOR'], ['state' => 'SELANGOR']];
    $live = batchWith($sites, 90.0);
    $staged = batchWith($sites, 90.0);

    $comparison = (new ImportComparison)->compare($staged, $live);

    expect($comparison['warnings'])->toBe([])
        ->and($comparison['licences'])->toBe(['added' => 0, 'removed' => 0, 'changed' => 0, 'unchanged' => 2]);
});

it('warns when a state disappears and the health score falls', function () {
    $live = batchWith([['state' => 'JOHOR'], ['state' => 'SELANGOR'], ['state' => 'SELANGOR']], 95.0);
    $staged = batchWith([['state' => 'SELANGOR'], ['state' => 'SELANGOR'], ['state' => 'SELANGOR', 'licence_no' => 'LA NEW']], 89.0);

    $comparison = (new ImportComparison)->compare($staged, $live);
    $codes = array_column($comparison['warnings'], 'code');

    expect($codes)->toContain('state_missing', 'health_dropped')->not->toContain('rows_dropped')
        ->and($comparison['states'])->toContain(['state' => 'JOHOR', 'before' => 1, 'after' => 0])
        ->and($comparison['licences'])->toMatchArray(['added' => 1, 'removed' => 1, 'changed' => 1])
        ->and($comparison['changed'][0]['changes'])->toBe([['field' => 'state', 'before' => 'JOHOR', 'after' => 'SELANGOR']])
        ->and($comparison['added'][0])->toMatchArray(['licence_no' => 'LA NEW', 'state' => 'SELANGOR', 'units' => 1]);
});

it('warns when the new file holds much less data', function () {
    $live = batchWith(array_fill(0, 10, ['units_ac' => 2, 'capacity_kw' => 44]), 90.0);
    $staged = batchWith(array_fill(0, 8, ['units_ac' => 2, 'capacity_kw' => 44]), 90.0);

    $codes = array_column((new ImportComparison)->compare($staged, $live)['warnings'], 'code');

    expect($codes)->toBe(['rows_dropped', 'units_dropped', 'installed_mw_dropped', 'licences_removed']);
});

it('lists every licence as new on the first import', function () {
    $staged = batchWith([['state' => 'JOHOR']], 100.0);

    $comparison = (new ImportComparison)->compare($staged, null);

    expect($comparison['against_import_id'])->toBeNull()
        ->and($comparison['totals']['rows'])->toBe(['before' => null, 'after' => 1])
        ->and($comparison['licences']['added'])->toBe(1)
        ->and($comparison['warnings'])->toBe([]);
});
