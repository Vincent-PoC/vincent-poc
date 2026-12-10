<?php

namespace App\Import;

/**
 * The source puts Kuala Lumpur and Putrajaya under one state, WILAYAH
 * PERSEKUTUAN. The dashboard shows them as two federal territories: rows whose
 * (cleaned) district is PUTRAJAYA go to PUTRAJAYA, every other WILAYAH
 * PERSEKUTUAN row to KUALA LUMPUR (in the 2026-11 export their districts and
 * addresses are all in Kuala Lumpur). Decided 2026-12-10; see docs/implementation.md.
 */
final class StateName
{
    public const FEDERAL_TERRITORY = 'WILAYAH PERSEKUTUAN';

    public static function resolve(string $state, string $district): string
    {
        $state = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $state)));

        if ($state !== self::FEDERAL_TERRITORY) {
            return $state;
        }

        return mb_strtoupper(trim($district)) === 'PUTRAJAYA' ? 'PUTRAJAYA' : 'KUALA LUMPUR';
    }
}
