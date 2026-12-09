<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\SpecParseRule;

it('stores the parsed chargers and their kW total', function () {
    $record = siteRecord();

    expect((new SpecParseRule)->apply($record))->toBe([])
        ->and($record->specParsed)->toBeTrue()
        ->and($record->specKw)->toBe(404.0)
        ->and($record->chargers)->toHaveCount(2);
});

it('flags a spec that cannot be parsed', function () {
    $record = siteRecord(['charger_spec' => '22kWac (3) & 60kWac (2)', 'units_ac' => '5', 'units_dc' => '0']);
    $issues = (new SpecParseRule)->apply($record);

    expect($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::SpecUnparsed)
        ->and($issues[0]->context['reason'])->toBe('format')
        ->and($record->specParsed)->toBeFalse()
        ->and($record->chargers)->toBe([]);
});

it('flags a spec whose unit counts disagree with the AC and DC columns', function () {
    $record = siteRecord(['charger_spec' => '22kW AC : 2 unit', 'units_ac' => '0', 'units_dc' => '2']);
    $issues = (new SpecParseRule)->apply($record);

    expect($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::SpecUnparsed)
        ->and($issues[0]->context)->toMatchArray(['reason' => 'units_mismatch', 'spec_ac' => 2, 'spec_dc' => 0, 'ac' => 0, 'dc' => 2])
        ->and($record->specParsed)->toBeFalse();
});
