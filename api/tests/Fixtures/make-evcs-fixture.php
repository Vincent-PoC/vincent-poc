<?php

/**
 * Builds tests/Fixtures/evcs-fixture.xlsx: a 16-row sample of the ST export
 * with at least one row for every cleaning rule. The values are modelled on
 * real rows. Regenerate after changing the rows:
 *
 *   docker compose exec api php tests/Fixtures/make-evcs-fixture.php
 *
 * Expected results are asserted in tests/Feature/Import/ImportCommandTest.php.
 *
 * Also builds evcs-fixture-next.xlsx, a "next export" of the same register for
 * the admin E2E test (upload, review, confirm, roll back): the last row is
 * gone and one capacity changed, so the review shows warnings.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$header = [
    'BIL.', 'NO. LESEN', 'NAMA PEMEGANG LESEN', 'ALAMAT PEPASANGAN', 'NEGERI', 'DAERAH',
    'KEUPAYAAN SETIAP UNIT PENGECAS', 'JUMLAH BILANGAN UNIT PENGECAS', 'DC', 'AC',
    'KAPASITI PEPASANGAN(kW)', 'TEMPOH SAH LESEN', 'JUMLAH BAY', 'AC BAY', 'DC BAY',
];

// [licence, holder, address, state, district, spec, total, dc, ac, kW, validity, bays, ac bays, dc bays]
$clean = ['LA 12/1/16/1 (D-EVCS)', 'EV CONNECTION SDN BHD', 'NO.1, JALAN SS 8/6, 47300 PETALING JAYA', 'SELANGOR', 'PETALING JAYA', "360kW DC : 1 unit\n22kW AC : 2 unit", 3, 1, 2, 404, '28/10/2022 - 27/10/2032', 4, 2, 2];

$rows = [
    // row 2: clean
    $clean,
    // row 3: exact_duplicate of row 2 (only BIL. differs)
    $clean,
    // rows 4-5: duplicate_licence (same number, different holders)
    ['LA 12/1/16/2 (D-EVCS)', 'GREEN EV CHARGE SDN BHD', 'LOT 2, JALAN AMPANG, 50450 KUALA LUMPUR', 'WILAYAH PERSEKUTUAN', 'KUALA LUMPUR', '50kW DC : 1 unit', 1, 1, 0, 50, '1/3/2024 - 28/2/2034', 1, 0, 1],
    ['LA 12/1/16/2 (D-EVCS)', 'PIXELBYTE SDN BHD', 'NO. 5, LEBUH PANTAI, 10300 GEORGETOWN', 'PULAU PINANG', 'GEORGETOWN', '7kW AC : 2 unit', 2, 0, 2, 14, '5/3/2024 - 4/3/2034', 2, 2, 0],
    // row 6: spec_unparsed (format)
    ['LA 12/1/16/3 (D-EVCS)', 'TESLA SDN BHD', 'PAVILION, 55100 KUALA LUMPUR', 'WILAYAH PERSEKUTUAN', 'KUALA LUMPUR', '22kWac (3) & 60kWac (2)', 5, 0, 5, 186, '2/2/2023 - 1/2/2033', 5, 5, 0],
    // row 7: spec_unparsed (spec says AC, columns say DC)
    ['LA 12/1/16/4 (D-EVCS)', 'TESLA SDN BHD', 'MID VALLEY, 59200 KUALA LUMPUR', 'WILAYAH PERSEKUTUAN', 'KUALA LUMPUR', '22kW AC : 2 unit', 2, 2, 0, 44, '2/2/2023 - 1/2/2033', 2, 0, 2],
    // row 8: kw_mismatch (spec 22 kW, column 220 kW)
    ['LA 12/1/16/5 (D-EVCS)', 'KINETA SDN BHD', 'JALAN TEBRAU, 80300 JOHOR BAHRU', 'JOHOR', 'JOHOR BAHRU', '22kW AC : 1 unit', 1, 0, 1, 220, '7/7/2023 - 6/7/2033', 1, 1, 0],
    // row 9: validity_format_fixed (missing separator)
    ['LA 12/1/16/6 (D-EVCS)', 'KINETA SDN BHD', 'JALAN SUTERA, 81200 JOHOR BAHRU', 'JOHOR', 'JOHOR BAHRU', '11kW AC : 2 unit', 2, 0, 2, 22, '2/7/2025 1/7/2035', 2, 2, 0],
    // row 10: validity_format_fixed (two-digit year)
    ['LA 12/1/16/7 (D-EVCS)', 'KINETA SDN BHD', 'JALAN SKUDAI, 81300 SKUDAI', 'JOHOR', 'SKUDAI', '11kW AC : 1 unit', 1, 0, 1, 11, '3/6/26 - 2/6/2036', 1, 1, 0],
    // row 11: date_invalid (ends before it starts)
    ['LA 12/1/16/8 (D-EVCS)', 'HANDAL GREEN MOBILITY SDN BHD', 'JALAN KUANTAN, 25200 KUANTAN', 'PAHANG', 'KUANTAN', '22kW AC : 1 unit', 1, 0, 1, 22, '30/4/2024 - 29/4/2024', 1, 1, 0],
    // row 12: date_invalid (unreadable year)
    ['LA 12/1/16/9 (D-EVCS)', 'HANDAL GREEN MOBILITY SDN BHD', 'JALAN IPOH, 30450 IPOH', 'PERAK', 'IPOH', '22kW AC : 1 unit', 1, 0, 1, 22, '8/9/2026 - 7/9/20236', 1, 1, 0],
    // row 13: licence_prefix_fixed (suffix variant)
    ['LA 12/1/16/10 (D_EVCS)', 'HANDAL GREEN MOBILITY SDN BHD', 'JALAN MELAKA, 75000 MELAKA', 'MELAKA', 'MELAKA TENGAH', '22kW AC : 2 unit', 2, 0, 2, 44, '1/8/2024 - 31/7/2034', 2, 2, 0],
    // row 14: licence_prefix_fixed (missing space)
    ['LA 12/1/16/11(D-EVCS)', 'HANDAL GREEN MOBILITY SDN BHD', 'JALAN SEREMBAN, 70000 SEREMBAN', 'NEGERI SEMBILAN', 'SEREMBAN', '22kW AC : 2 unit', 2, 0, 2, 44, '1/8/2024 - 31/7/2034', 2, 2, 0],
    // row 15: name_alias_applied (holder spelling variant and district variant)
    ['LA 12/1/16/12 (D-EVCS)', 'EV CONNECTION SDN. BHD.', 'JALAN BATU FERRINGHI, 11100 PULAU PINANG', 'PULAU PINANG', 'BATU FERRINGI', '7kW AC : 2 unit', 2, 0, 2, 14, '1/9/2023 - 31/8/2033', 2, 2, 0],
    // row 16: reversed spec format, parsed
    ['LA 12/1/16/13 (D-EVCS)', 'EV CONNECTION SDN BHD', 'JALAN KLANG LAMA, 58000 KUALA LUMPUR', 'WILAYAH PERSEKUTUAN', 'KUALA LUMPUR', '1 unit = 60 kWdc 2 unit = 11 kWac', 3, 1, 2, 82, '6/7/2023 - 5/7/2033', 3, 2, 1],
    // row 17: licence in another format, left unchanged
    ['ST(IP/JPE/L)12/1/16/1234', 'RECHARGE XOLUTIONS SDN BHD', 'JALAN SULTAN, 05000 ALOR SETAR', 'KEDAH', 'ALOR SETAR', '50kW DC : 1 unit', 1, 1, 0, 50, '19/2/2024 - 18/2/2034', 1, 0, 1],
];

/**
 * @param  list<list<string|int>>  $rows
 */
function writeFixture(array $header, array $rows, string $file): void
{
    $sheet = (new Spreadsheet)->getActiveSheet();
    foreach ([$header, ...array_map(fn (array $row, int $i): array => [$i + 1, ...$row], $rows, array_keys($rows))] as $r => $cells) {
        foreach (array_values($cells) as $c => $value) {
            // Every cell is text, as in the source export.
            $sheet->setCellValueExplicit([$c + 1, $r + 1], (string) $value, DataType::TYPE_STRING);
        }
    }

    (new Xlsx($sheet->getParent()))->save(__DIR__.'/'.$file);
    echo "Wrote tests/Fixtures/{$file} (".count($rows)." rows)\n";
}

writeFixture($header, $rows, 'evcs-fixture.xlsx');

$next = array_slice($rows, 0, -1);
foreach ($next as $i => $row) {
    if ($row[0] === 'LA 12/1/16/11(D-EVCS)') {
        $next[$i][9] = 66;
    }
}
writeFixture($header, $next, 'evcs-fixture-next.xlsx');
