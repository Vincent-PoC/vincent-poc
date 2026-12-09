<?php

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\ExactDuplicateRule;

it('keeps the first row and excludes later identical rows that differ only in BIL.', function () {
    $rule = new ExactDuplicateRule;
    $first = siteRecord(['source_no' => '1'], sourceRow: 2);
    $second = siteRecord(['source_no' => '2'], sourceRow: 3);

    expect($rule->apply($first))->toBe([])
        ->and($first->excluded)->toBeFalse();

    $issues = $rule->apply($second);

    expect($second->excluded)->toBeTrue()
        ->and($issues)->toHaveCount(1)
        ->and($issues[0]->code)->toBe(IssueCode::ExactDuplicate)
        ->and($issues[0]->context)->toBe(['duplicate_of_row' => 2]);
});

it('does not treat rows that differ in any other column as duplicates', function () {
    $rule = new ExactDuplicateRule;
    $rule->apply(siteRecord());
    $other = siteRecord(['source_no' => '2', 'address' => 'ANOTHER ADDRESS'], sourceRow: 3);

    expect($rule->apply($other))->toBe([])
        ->and($other->excluded)->toBeFalse();
});
