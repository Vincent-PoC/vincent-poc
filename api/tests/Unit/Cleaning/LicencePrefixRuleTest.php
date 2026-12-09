<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\LicencePrefixRule;

it('normalises licence number variants', function (string $raw, string $expected) {
    $record = siteRecord(['licence_no' => $raw]);
    $issues = (new LicencePrefixRule)->apply($record);

    expect($record->licenceNo)->toBe($expected)
        ->and($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::LicencePrefixFixed)
        ->and($issues[0]->context)->toBe(['from' => $raw, 'to' => $expected]);
})->with([
    ['LA 12/1/16/123 (D_EVCS)', 'LA 12/1/16/123 (D-EVCS)'],
    ['LA 12/1/16/123 (D- EVCS)', 'LA 12/1/16/123 (D-EVCS)'],
    ['LA 12/1/16/123 (DEVCS)', 'LA 12/1/16/123 (D-EVCS)'],
    ['LA 12/1/16/1234 (D-VCS)', 'LA 12/1/16/1234 (D-EVCS)'],
    ['LA 12/1/16/1234 (EVCS)', 'LA 12/1/16/1234 (D-EVCS)'],
    ['LA 12/1/16/1234 ( D-EVCS)', 'LA 12/1/16/1234 (D-EVCS)'],
    ['LA 12/1/16/1234(D-EVCS)', 'LA 12/1/16/1234 (D-EVCS)'],
]);

it('leaves canonical and unknown formats alone', function (string $raw) {
    $record = siteRecord(['licence_no' => $raw]);

    expect((new LicencePrefixRule)->apply($record))->toBe([])
        ->and($record->licenceNo)->toBe($raw);
})->with([
    'canonical' => 'LA 12/1/16/1 (D-EVCS)',
    'other authority format' => 'ST(IP/JPE/L)12/1/16/1234',
    'stray digit' => 'LA 12/1/16/123 4 (D-EVCS)',
]);
