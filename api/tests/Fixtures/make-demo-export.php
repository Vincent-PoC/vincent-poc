<?php

/**
 * Builds the "next export" for the demo (docs/demo.md): a copy of the real
 * export with the Perlis rows removed and 60 kW added to three capacities, so
 * the upload review shows removed and changed licences and one warning
 * ("No charging units in the new file for: Perlis"). Discard it after the
 * demo; it is never meant to go live. Needs the real export, which is not
 * committed; the output is gitignored too.
 *
 *   docker compose exec api php -d memory_limit=1G tests/Fixtures/make-demo-export.php
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$dir = __DIR__.'/../../storage/app/private/imports';
$source = $dir.'/EVCS_Full_Data_Export.xlsx';
$target = $dir.'/demo-next-export.xlsx';

if (! is_file($source)) {
    fwrite(STDERR, "Put the real export at storage/app/private/imports/EVCS_Full_Data_Export.xlsx first.\n");
    exit(1);
}

$book = IOFactory::load($source);
$sheet = $book->getActiveSheet();
$rows = $sheet->toArray(null, false, false, false);
$normalise = fn (mixed $cell): string => strtoupper(trim((string) $cell));

$header = null;
foreach ($rows as $index => $row) {
    if (in_array('NEGERI', array_map($normalise, $row), true)) {
        $header = $index;
        break;
    }
}
if ($header === null) {
    fwrite(STDERR, "No header row with NEGERI found.\n");
    exit(1);
}

$columns = array_map($normalise, $rows[$header]);
$state = (int) array_search('NEGERI', $columns, true);
$capacity = (int) array_search('KAPASITI PEPASANGAN(KW)', $columns, true);
$licence = (int) array_search('NO. LESEN', $columns, true);

// Rows are 0-based here and 1-based in the sheet.
$changed = [];
foreach ([$header + 101, $header + 701, $header + 1501] as $index) {
    $cell = $sheet->getCell([$capacity + 1, $index + 1]);
    $cell->setValue((float) $cell->getValue() + 60);
    $changed[] = $rows[$index][$licence];
}

$removed = 0;
for ($index = count($rows) - 1; $index > $header; $index--) {
    if ($normalise($rows[$index][$state]) === 'PERLIS') {
        $sheet->removeRow($index + 1);
        $removed++;
    }
}

IOFactory::createWriter($book, 'Xlsx')->save($target);

echo "Wrote storage/app/private/imports/demo-next-export.xlsx: {$removed} Perlis rows removed, capacity +60 kW on ".implode(', ', $changed).PHP_EOL;
