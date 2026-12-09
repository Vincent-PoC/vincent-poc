<?php

namespace App\Cleaning\Rules;

use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * name_alias_applied (districts): merges district spelling variants found in
 * the 2026-11 export, e.g. the three spellings of Batu Ferringhi, so district
 * filters group correctly. Licence holder names are merged by HolderAliasRule.
 */
final class DistrictAliasRule implements RowRule
{
    /** @var array<string, string> variant => canonical */
    private const ALIASES = [
        'BATU FERINGGI' => 'BATU FERRINGHI',
        'BATU FERRINGI' => 'BATU FERRINGHI',
        'CAMERON HIGHLAND' => 'CAMERON HIGHLANDS',
        'GENTING HIGHLAND' => 'GENTING HIGHLANDS',
        'SEBERANG PRAI' => 'SEBERANG PERAI',
        'TANJONG BUNGAH' => 'TANJUNG BUNGAH',
        'TANJONG TOKONG' => 'TANJUNG TOKONG',
        'TELOK PANGLIMA GARANG' => 'TELUK PANGLIMA GARANG',
        'ULU LANGAT' => 'HULU LANGAT',
        'KALNG' => 'KLANG',
        'RAYA, 43200 CHERAS' => 'CHERAS',
    ];

    public function apply(SiteRecord $record): array
    {
        $key = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $record->district)));
        $canonical = self::ALIASES[$key] ?? null;

        if ($canonical === null || $canonical === $record->district) {
            return [];
        }

        $original = $record->district;
        $record->district = $canonical;

        return [new Issue(
            IssueCode::NameAliasApplied,
            "district \"{$original}\" merged into \"{$canonical}\"",
            ['field' => 'district', 'from' => $original, 'to' => $canonical],
        )];
    }
}
