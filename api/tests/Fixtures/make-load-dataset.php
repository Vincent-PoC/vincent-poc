<?php

/**
 * Builds a synthetic export for the k6 load tests: the same columns and value
 * formats as the ST export, at full size (2,600 rows by default), so the
 * queries the load test hits work on a realistic amount of data. The names and
 * addresses are made up; the real export is not committed. Output is gitignored.
 *
 *   docker compose exec api php tests/Fixtures/make-load-dataset.php [rows]
 *   docker compose exec api php artisan evcs:import storage/app/private/imports/load-dataset.xlsx
 *
 * About 3% of the rows carry problems the cleaning rules flag (unreadable
 * specs, kW mismatches, invalid periods), as in the real export.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$rows = max(1, (int) ($argv[1] ?? 2600));
mt_srand(20261210); // same file every run

$header = [
    'BIL.', 'NO. LESEN', 'NAMA PEMEGANG LESEN', 'ALAMAT PEPASANGAN', 'NEGERI', 'DAERAH',
    'KEUPAYAAN SETIAP UNIT PENGECAS', 'JUMLAH BILANGAN UNIT PENGECAS', 'DC', 'AC',
    'KAPASITI PEPASANGAN(kW)', 'TEMPOH SAH LESEN', 'JUMLAH BAY', 'AC BAY', 'DC BAY',
];

// State => districts, weighted roughly like the real export (Selangor and KL first).
$places = [
    'SELANGOR' => ['PETALING JAYA', 'SHAH ALAM', 'SUBANG JAYA', 'KLANG', 'PUCHONG', 'CYBERJAYA', 'SEPANG', 'RAWANG'],
    'WILAYAH PERSEKUTUAN' => ['KUALA LUMPUR', 'KUALA LUMPUR', 'KUALA LUMPUR', 'PUTRAJAYA'],
    'PULAU PINANG' => ['GEORGETOWN', 'BAYAN LEPAS', 'BUTTERWORTH', 'BUKIT MERTAJAM'],
    'JOHOR' => ['JOHOR BAHRU', 'SKUDAI', 'ISKANDAR PUTERI', 'BATU PAHAT', 'MUAR'],
    'PERAK' => ['IPOH', 'TAIPING', 'KINTA'],
    'PAHANG' => ['KUANTAN', 'BENTONG', 'GENTING HIGHLANDS'],
    'KEDAH' => ['ALOR SETAR', 'SUNGAI PETANI', 'LANGKAWI'],
    'NEGERI SEMBILAN' => ['SEREMBAN', 'NILAI', 'PORT DICKSON'],
    'MELAKA' => ['MELAKA TENGAH', 'ALOR GAJAH'],
    'TERENGGANU' => ['KUALA TERENGGANU', 'KEMAMAN'],
    'KELANTAN' => ['KOTA BHARU'],
    'PERLIS' => ['KANGAR'],
];
$stateWeights = [30, 30, 13, 10, 4, 4, 2, 2, 2, 1, 1, 1];

// [spec text, units AC, units DC, kW]
$specs = [
    ['22kW AC : 2 unit', 2, 0, 44],
    ['7kW AC : 2 unit', 2, 0, 14],
    ['11kW AC : 1 unit', 1, 0, 11],
    ['22kW AC : 4 unit', 4, 0, 88],
    ['60kW DC : 1 unit', 0, 1, 60],
    ["120kW DC : 1 unit\n22kW AC : 2 unit", 2, 1, 164],
    ['180kW DC : 2 unit', 0, 2, 360],
    ["360kW DC : 1 unit\n22kW AC : 2 unit", 2, 1, 404],
    ["30kW DC : 1 unit\n7kW AC : 2 unit", 2, 1, 44],
    ['50kW DC : 1 unit', 0, 1, 50],
];

$holders = [];
for ($i = 1; $i <= 300; $i++) {
    $holders[] = sprintf('SYNTHETIC CHARGING %03d SDN BHD', $i);
}

function pick(array $items, ?array $weights = null): mixed
{
    if ($weights === null) {
        return $items[mt_rand(0, count($items) - 1)];
    }
    $r = mt_rand(1, array_sum($weights));
    foreach ($items as $i => $item) {
        $r -= $weights[$i];
        if ($r <= 0) {
            return $item;
        }
    }

    return end($items);
}

$sheet = (new Spreadsheet)->getActiveSheet();
$write = function (int $r, array $cells) use ($sheet): void {
    foreach (array_values($cells) as $c => $value) {
        $sheet->setCellValueExplicit([$c + 1, $r], (string) $value, DataType::TYPE_STRING);
    }
};
$write(1, $header);

$states = array_keys($places);
for ($n = 1; $n <= $rows; $n++) {
    $state = pick($states, $stateWeights);
    $district = pick($places[$state]);
    // A few big operators and a long tail, as in the real data.
    $holder = $holders[(int) floor(300 * (mt_rand() / mt_getrandmax()) ** 3)];
    [$spec, $ac, $dc, $kw] = pick($specs);

    $start = mktime(0, 0, 0, mt_rand(1, 12), mt_rand(1, 28), mt_rand(2022, 2026));
    $validity = date('j/n/Y', $start).' - '.date('j/n/Y', strtotime('+10 years -1 day', $start));

    $roll = mt_rand(1, 100);
    if ($roll === 1) {
        $spec = 'Refer to attachment';           // spec_unparsed
    } elseif ($roll === 2) {
        $kw *= 10;                                // kw_mismatch
    } elseif ($roll === 3) {
        $validity = date('j/n/Y', $start).' - 1/1/2020'; // date_invalid
    }

    $write($n + 1, [
        $n,
        "LA 12/1/16/{$n} (D-EVCS)",
        $holder,
        sprintf('LOT %d, JALAN %d/%d, %s, %s', mt_rand(1, 999), mt_rand(1, 30), mt_rand(1, 9), $district, $state),
        $state,
        $district,
        $spec,
        $ac + $dc,
        $dc,
        $ac,
        $kw,
        $validity,
        $ac + $dc,
        $ac,
        $dc,
    ]);
}

$out = __DIR__.'/../../storage/app/private/imports/load-dataset.xlsx';
@mkdir(dirname($out), 0775, true);
(new Xlsx($sheet->getParent()))->save($out);
echo "Wrote storage/app/private/imports/load-dataset.xlsx ({$rows} rows)\n";
