<?php

use App\Cleaning\Rules\HolderAliasRule;
use App\Models\ImportIssue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('merges spelling variants into the most common spelling', function () {
    $batch = seedSites([
        ['holder_name' => 'EV CONNECTION SDN BHD'],
        ['holder_name' => 'EV CONNECTION SDN BHD'],
        ['holder_name' => 'EV CONNECTION SDN. BHD.'],
        ['holder_name' => 'TESLA SDN.BHD.'],
        ['holder_name' => 'TESLA SDN. BHD.'],
        ['holder_name' => 'TESLA SDN. BHD.'],
    ]);

    expect((new HolderAliasRule)->apply($batch->id))->toBe(2);

    expect(DB::table('site_rows')->orderBy('source_row')->pluck('holder_name')->all())->toBe([
        'EV CONNECTION SDN BHD',
        'EV CONNECTION SDN BHD',
        'EV CONNECTION SDN BHD',
        'TESLA SDN. BHD.',
        'TESLA SDN. BHD.',
        'TESLA SDN. BHD.',
    ]);

    $issue = ImportIssue::where('source_row', 4)->sole();
    expect($issue->code)->toBe('name_alias_applied')
        ->and($issue->context)->toBe(['to' => 'EV CONNECTION SDN BHD', 'from' => 'EV CONNECTION SDN. BHD.', 'field' => 'holder_name'])
        ->and(ImportIssue::count())->toBe(2);
});

it('breaks ties with the alphabetically first spelling', function () {
    $batch = seedSites([
        ['holder_name' => 'NZ WHEELS SDN. BHD.'],
        ['holder_name' => 'NZ WHEELS SDN BHD'],
    ]);

    (new HolderAliasRule)->apply($batch->id);

    expect(DB::table('site_rows')->distinct()->pluck('holder_name')->all())->toBe(['NZ WHEELS SDN BHD']);
});

it('leaves companies with a single spelling alone', function () {
    $batch = seedSites([['holder_name' => 'KINETA SDN. BHD.'], ['holder_name' => 'KINETA SDN. BHD.']]);

    expect((new HolderAliasRule)->apply($batch->id))->toBe(0)
        ->and(ImportIssue::count())->toBe(0);
});
