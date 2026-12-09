<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\SiteRecord;

/**
 * A cleaning rule applied to one row at a time. It may update the record and
 * returns the issues it found (empty when the row is clean for this rule).
 */
interface RowRule
{
    /**
     * @return list<Issue>
     */
    public function apply(SiteRecord $record): array;
}
