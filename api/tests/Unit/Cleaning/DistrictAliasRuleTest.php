<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\DistrictAliasRule;

it('merges district spelling variants', function (string $raw, string $expected) {
    $record = siteRecord(['district' => $raw]);
    $issues = (new DistrictAliasRule)->apply($record);

    expect($record->district)->toBe($expected)
        ->and($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::NameAliasApplied)
        ->and($issues[0]->context)->toBe(['field' => 'district', 'from' => $raw, 'to' => $expected]);
})->with([
    ['BATU FERINGGI', 'BATU FERRINGHI'],
    ['BATU FERRINGI', 'BATU FERRINGHI'],
    ['GENTING HIGHLAND', 'GENTING HIGHLANDS'],
    ['KALNG', 'KLANG'],
]);

it('leaves canonical and unrelated districts alone', function (string $district) {
    $record = siteRecord(['district' => $district]);

    expect((new DistrictAliasRule)->apply($record))->toBe([])
        ->and($record->district)->toBe($district);
})->with([
    'BATU FERRINGHI',
    // Different places, not spelling variants.
    'AYER ITAM',
    'AYER HITAM',
]);
