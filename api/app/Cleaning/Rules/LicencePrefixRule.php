<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * licence_prefix_fixed: rewrites licence numbers to "LA a/b/c/d (D-EVCS)".
 * Covers suffix variants (D_EVCS, D-VCS, DEVCS, EVCS, "D- EVCS", "( D-EVCS)")
 * and missing or extra spaces. Numbers in any other format are left as they are.
 */
final class LicencePrefixRule implements RowRule
{
    private const PATTERN = '/^LA\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)\s*\(\s*D?\s*[-_]?\s*E?VCS\s*\)$/i';

    public function apply(SiteRecord $record): array
    {
        if (! preg_match(self::PATTERN, $record->licenceNo, $m)) {
            return [];
        }

        $canonical = sprintf('LA %s/%s/%s/%s (D-EVCS)', $m[1], $m[2], $m[3], $m[4]);
        if ($canonical === $record->licenceNo) {
            return [];
        }

        $original = $record->licenceNo;
        $record->licenceNo = $canonical;

        return [new Issue(
            IssueCode::LicencePrefixFixed,
            "Licence number normalised from \"{$original}\"",
            ['from' => $original, 'to' => $canonical],
        )];
    }
}
