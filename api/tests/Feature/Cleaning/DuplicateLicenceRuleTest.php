<?php

use App\Cleaning\Rules\DuplicateLicenceRule;
use App\Models\ImportIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('flags every row that shares a licence number and keeps them all', function () {
    $batch = seedSites([
        ['licence_no' => 'LA 12/1/16/1 (D-EVCS)', 'holder_name' => 'A SDN BHD'],
        ['licence_no' => 'LA 12/1/16/1 (D-EVCS)', 'holder_name' => 'B SDN BHD'],
        ['licence_no' => 'LA 12/1/16/2 (D-EVCS)'],
    ]);

    expect((new DuplicateLicenceRule)->apply($batch->id))->toBe(2);

    $issues = ImportIssue::where('import_id', $batch->id)->orderBy('source_row')->get();
    expect($issues->pluck('source_row')->all())->toBe([2, 3])
        ->and($issues->pluck('code')->unique()->all())->toBe(['duplicate_licence'])
        ->and($issues[0]->context)->toBe(['licence_no' => 'LA 12/1/16/1 (D-EVCS)']);
});

it('only looks at the given import', function () {
    seedSites([['licence_no' => 'LA 1/1/1/1 (D-EVCS)'], ['licence_no' => 'LA 1/1/1/1 (D-EVCS)']]);
    $other = seedSites([['licence_no' => 'LA 1/1/1/1 (D-EVCS)']]);

    expect((new DuplicateLicenceRule)->apply($other->id))->toBe(0);
});
