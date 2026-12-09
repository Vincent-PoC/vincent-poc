<?php

namespace App\Stats;

/**
 * Power bands for the "is there enough fast charging?" chart. They cover every
 * kW value in the data (agreed 2026-12-09): the proposal's bands plus the gaps
 * below 50 kW DC, 61-89 kW DC and above 22 kW AC.
 *
 * Bands are checked in order within each type; a charger falls into the first
 * band whose upper limit it does not exceed (null = no limit).
 */
final class PowerBand
{
    /** @var list<array{key: string, type: 'AC'|'DC', label: string, max: int|float|null, inclusive: bool}> */
    public const BANDS = [
        ['key' => 'ac_up_to_7_4', 'type' => 'AC', 'label' => '≤ 7.4 kW', 'max' => 7.4, 'inclusive' => true],
        ['key' => 'ac_11', 'type' => 'AC', 'label' => '11 kW', 'max' => 11, 'inclusive' => true],
        ['key' => 'ac_22', 'type' => 'AC', 'label' => '22 kW', 'max' => 22, 'inclusive' => true],
        ['key' => 'ac_over_22', 'type' => 'AC', 'label' => '> 22 kW', 'max' => null, 'inclusive' => true],
        ['key' => 'dc_under_50', 'type' => 'DC', 'label' => '< 50 kW', 'max' => 50, 'inclusive' => false],
        ['key' => 'dc_50_89', 'type' => 'DC', 'label' => '50–89 kW', 'max' => 90, 'inclusive' => false],
        ['key' => 'dc_90_180', 'type' => 'DC', 'label' => '90–180 kW', 'max' => 180, 'inclusive' => true],
        ['key' => 'dc_over_180', 'type' => 'DC', 'label' => '> 180 kW', 'max' => null, 'inclusive' => true],
    ];

    /**
     * SQL CASE expression mapping a charger (type and kW expressions) to a band key.
     * Built only from the constants above, so it is safe to inline.
     */
    public static function caseSql(string $type, string $kw): string
    {
        $whens = [];
        foreach (self::BANDS as $band) {
            $condition = "{$type} = '{$band['type']}'";
            if ($band['max'] !== null) {
                $condition .= " and {$kw} ".($band['inclusive'] ? '<=' : '<')." {$band['max']}";
            }
            $whens[] = "when {$condition} then '{$band['key']}'";
        }

        return 'case '.implode(' ', $whens).' end';
    }
}
