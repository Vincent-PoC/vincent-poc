<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\ValidityFormatRule;

it('repairs a missing separator or a two-digit year', function (string $raw, string $expected) {
    $record = siteRecord(['validity' => $raw]);
    $issues = (new ValidityFormatRule)->apply($record);

    expect($record->validity)->toBe($expected)
        ->and($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::ValidityFormatFixed);
})->with([
    'no separator' => ['2/7/2025 1/7/2035', '02/07/2025 - 01/07/2035'],
    'two-digit year' => ['3/6/26 - 2/6/2036', '03/06/2026 - 02/06/2036'],
]);

it('leaves standard periods alone', function (string $raw) {
    $record = siteRecord(['validity' => $raw]);

    expect((new ValidityFormatRule)->apply($record))->toBe([])
        ->and($record->validity)->toBe($raw);
})->with([
    '28/10/2022 - 27/10/2032',
    '4/11/2022 - 3/11/2032',
    '2/2/2023 -1/2/2033',
]);

it('does not guess at periods it cannot repair', function () {
    $record = siteRecord(['validity' => '8/9/2026 - 7/9/20236']);

    expect((new ValidityFormatRule)->apply($record))->toBe([])
        ->and($record->validity)->toBe('8/9/2026 - 7/9/20236');
});
