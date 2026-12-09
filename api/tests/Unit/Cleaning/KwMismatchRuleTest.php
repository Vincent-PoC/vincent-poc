<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\KwMismatchRule;
use App\Cleaning\Rules\SpecParseRule;
use App\Cleaning\SiteRecord;

function parsedRecord(string $spec, string $capacity): SiteRecord
{
    $record = siteRecord(['charger_spec' => $spec, 'capacity_kw' => $capacity, 'units_ac' => '1', 'units_dc' => '0']);
    (new SpecParseRule)->apply($record);

    return $record;
}

it('records the difference when the spec kW differs from the capacity column', function () {
    $issues = (new KwMismatchRule)->apply(parsedRecord('22kW AC : 1 unit', '220'));

    expect($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::KwMismatch)
        ->and($issues[0]->context)->toBe(['spec_kw' => 22.0, 'capacity_kw' => 220.0, 'diff_kw' => -198.0]);
});

it('ignores rounding differences', function () {
    expect((new KwMismatchRule)->apply(parsedRecord('25.7kW AC : 1 unit', '25.78')))->toBe([]);
});

it('skips rows whose spec was not parsed', function () {
    $record = siteRecord(['charger_spec' => '22.00 kW : 1 unit', 'capacity_kw' => '999']);
    (new SpecParseRule)->apply($record);

    expect((new KwMismatchRule)->apply($record))->toBe([]);
});
