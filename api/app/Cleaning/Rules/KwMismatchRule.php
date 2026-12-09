<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * kw_mismatch: the kW total of the parsed spec differs from the
 * KAPASITI PEPASANGAN(kW) column. The column stays the source of truth for
 * installed MW; the difference is recorded. Run after SpecParseRule.
 */
final class KwMismatchRule implements RowRule
{
    /** Differences up to this many kW are treated as rounding. */
    private const TOLERANCE_KW = 0.1;

    public function apply(SiteRecord $record): array
    {
        if (! $record->specParsed || $record->specKw === null) {
            return [];
        }

        $capacity = $record->float('capacity_kw');
        $diff = round($record->specKw - $capacity, 2);
        if (abs($diff) <= self::TOLERANCE_KW) {
            return [];
        }

        return [new Issue(
            IssueCode::KwMismatch,
            "Spec adds up to {$record->specKw} kW but the capacity column says {$capacity} kW",
            ['spec_kw' => $record->specKw, 'capacity_kw' => $capacity, 'diff_kw' => $diff],
        )];
    }
}
