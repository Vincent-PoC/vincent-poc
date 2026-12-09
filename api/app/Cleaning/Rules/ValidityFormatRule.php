<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * validity_format_fixed: repairs a validity period written without the " - "
 * separator or with a two-digit year, and rewrites it as dd/mm/yyyy - dd/mm/yyyy.
 * Periods it cannot repair are left for DateValidityRule to flag.
 */
final class ValidityFormatRule implements RowRule
{
    public const STANDARD = '/^(\d{1,2})\/(\d{1,2})\/(\d{4})\s*-\s*(\d{1,2})\/(\d{1,2})\/(\d{4})$/';

    private const REPAIRABLE = '/^(\d{1,2})\/(\d{1,2})\/(\d{4}|\d{2})\s*-?\s*(\d{1,2})\/(\d{1,2})\/(\d{4}|\d{2})$/';

    public function apply(SiteRecord $record): array
    {
        $value = $record->validity;
        if (preg_match(self::STANDARD, $value) || ! preg_match(self::REPAIRABLE, $value, $m)) {
            return [];
        }

        $year = fn (string $y): string => strlen($y) === 2 ? '20'.$y : $y;
        $fixed = sprintf(
            '%02d/%02d/%s - %02d/%02d/%s',
            $m[1], $m[2], $year($m[3]), $m[4], $m[5], $year($m[6]),
        );
        $record->validity = $fixed;

        return [new Issue(
            IssueCode::ValidityFormatFixed,
            "Validity period reformatted from \"{$value}\"",
            ['from' => $value, 'to' => $fixed],
        )];
    }
}
