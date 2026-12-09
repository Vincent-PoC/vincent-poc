<?php

namespace App\Import;

/**
 * The only place that knows the Malay column names of the ST export.
 * Everything past the importer uses the English keys.
 */
final class SourceColumns
{
    /** @var array<string, string> source header => English key */
    public const MAP = [
        'BIL.' => 'source_no',
        'NO. LESEN' => 'licence_no',
        'NAMA PEMEGANG LESEN' => 'holder_name',
        'ALAMAT PEPASANGAN' => 'address',
        'NEGERI' => 'state',
        'DAERAH' => 'district',
        'KEUPAYAAN SETIAP UNIT PENGECAS' => 'charger_spec',
        'JUMLAH BILANGAN UNIT PENGECAS' => 'units_total',
        'DC' => 'units_dc',
        'AC' => 'units_ac',
        'KAPASITI PEPASANGAN(KW)' => 'capacity_kw',
        'TEMPOH SAH LESEN' => 'validity',
        'JUMLAH BAY' => 'bays_total',
        'AC BAY' => 'bays_ac',
        'DC BAY' => 'bays_dc',
    ];

    /**
     * @param  list<string>  $header
     * @return array<string, int> English key => column index
     *
     * @throws InvalidSourceFile when a column is missing
     */
    public static function index(array $header): array
    {
        $positions = [];
        foreach ($header as $i => $cell) {
            $positions[mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $cell)))] = $i;
        }

        $index = [];
        $missing = [];
        foreach (self::MAP as $source => $key) {
            if (! isset($positions[$source])) {
                $missing[] = $source;

                continue;
            }
            $index[$key] = $positions[$source];
        }

        if ($missing) {
            throw new InvalidSourceFile('Missing column(s): '.implode(', ', $missing));
        }

        return $index;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $index
     * @return array<string, string>
     */
    public static function map(array $cells, array $index): array
    {
        $row = [];
        foreach ($index as $key => $i) {
            $row[$key] = trim($cells[$i] ?? '');
        }

        return $row;
    }
}
