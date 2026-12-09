<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\DateValidityRule;

it('sets valid_from and valid_to for a readable period', function () {
    $record = siteRecord(['validity' => '4/11/2022 - 3/11/2032']);

    expect((new DateValidityRule)->apply($record))->toBe([])
        ->and($record->validFrom)->toBe('2022-11-04')
        ->and($record->validTo)->toBe('2032-11-03');
});

it('flags invalid periods and leaves the dates empty', function (string $validity) {
    $record = siteRecord(['validity' => $validity]);
    $issues = (new DateValidityRule)->apply($record);

    expect($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::DateInvalid)
        ->and($issues[0]->context)->toBe(['validity' => $validity])
        ->and($record->validFrom)->toBeNull()
        ->and($record->validTo)->toBeNull();
})->with([
    'ends before it starts' => '30/4/2024 - 29/4/2024',
    'start year 2035, ends earlier' => '15/4/2035 - 14/4/2035',
    'unreadable year' => '8/9/2026 - 7/9/20236',
    'impossible date' => '31/2/2024 - 30/2/2034',
]);
