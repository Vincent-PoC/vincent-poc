<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * exact_duplicate: a row identical to an earlier one in every column except
 * BIL. (the running number). Only the first row of each group is kept.
 *
 * Stateful: use one instance per import, and run it before the other rules.
 */
final class ExactDuplicateRule implements RowRule
{
    /** @var array<string, int> hash => first source row */
    private array $seen = [];

    public function apply(SiteRecord $record): array
    {
        $values = $record->raw;
        unset($values['source_no']);
        $key = hash('sha256', (string) json_encode($values));

        if (! isset($this->seen[$key])) {
            $this->seen[$key] = $record->sourceRow;

            return [];
        }

        $record->excluded = true;
        $first = $this->seen[$key];

        return [new Issue(
            IssueCode::ExactDuplicate,
            "Identical to row {$first} apart from BIL.; not imported",
            ['duplicate_of_row' => $first],
        )];
    }
}
