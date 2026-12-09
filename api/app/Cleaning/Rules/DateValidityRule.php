<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * date_invalid: sets valid_from / valid_to from the validity period, or leaves
 * both empty and flags the row when the period cannot be read, contains an
 * impossible date, or ends on or before the day it starts.
 * Run after ValidityFormatRule. Flagged rows are excluded from the trend chart.
 */
final class DateValidityRule implements RowRule
{
    public function apply(SiteRecord $record): array
    {
        $value = $record->validity;

        if (! preg_match(ValidityFormatRule::STANDARD, $value, $m)) {
            return [$this->invalid($value, 'Validity period cannot be read')];
        }

        [$fromDay, $fromMonth, $fromYear, $toDay, $toMonth, $toYear] = array_map('intval', array_slice($m, 1));

        if (! checkdate($fromMonth, $fromDay, $fromYear) || ! checkdate($toMonth, $toDay, $toYear)) {
            return [$this->invalid($value, 'Validity period contains a date that does not exist')];
        }

        $from = sprintf('%04d-%02d-%02d', $fromYear, $fromMonth, $fromDay);
        $to = sprintf('%04d-%02d-%02d', $toYear, $toMonth, $toDay);

        if ($to <= $from) {
            return [$this->invalid($value, 'Validity period ends on or before its start date')];
        }

        $record->validFrom = $from;
        $record->validTo = $to;

        return [];
    }

    private function invalid(string $value, string $message): Issue
    {
        return new Issue(IssueCode::DateInvalid, "{$message}: \"{$value}\"", ['validity' => $value]);
    }
}
