<?php

use App\Import\InvalidSourceFile;
use App\Import\SourceColumns;

it('maps the Malay headers to English keys, whatever the column order', function () {
    $header = array_reverse(array_keys(SourceColumns::MAP));
    $index = SourceColumns::index(array_map(fn (string $h): string => " {$h} ", $header));

    expect(array_keys($index))->toEqualCanonicalizing(array_values(SourceColumns::MAP))
        ->and($index['source_no'])->toBe(count($header) - 1);
});

it('accepts the capacity header in its original case', function () {
    $header = array_keys(SourceColumns::MAP);
    $header[array_search('KAPASITI PEPASANGAN(KW)', $header, true)] = 'KAPASITI PEPASANGAN(kW)';

    expect(SourceColumns::index($header))->toHaveKey('capacity_kw');
});

it('rejects a file with missing columns', function () {
    $header = array_values(array_diff(array_keys(SourceColumns::MAP), ['NEGERI', 'DC']));

    SourceColumns::index($header);
})->throws(InvalidSourceFile::class, 'Missing column(s): NEGERI, DC');
