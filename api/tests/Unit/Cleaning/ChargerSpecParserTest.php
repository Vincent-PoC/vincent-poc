<?php

use App\Cleaning\ChargerSpecParser;

it('parses spec formats found in the export', function (string $spec, array $expected) {
    expect((new ChargerSpecParser)->parse($spec))->toBe($expected);
})->with([
    'multi-line' => ["360kW DC : 1 unit\n22kW AC : 2 unit", [
        ['type' => 'DC', 'kw' => 360.0, 'units' => 1],
        ['type' => 'AC', 'kw' => 22.0, 'units' => 2],
    ]],
    'one line, ampersand, truncated unit' => ['22kW AC : 1 unit & 11kW AC : 1 uni', [
        ['type' => 'AC', 'kw' => 22.0, 'units' => 1],
        ['type' => 'AC', 'kw' => 11.0, 'units' => 1],
    ]],
    'lower-case type, dash' => ['22kWac - 2 unit, 47kWdc - 2 unit 240kWdc - 1 Unit', [
        ['type' => 'AC', 'kw' => 22.0, 'units' => 2],
        ['type' => 'DC', 'kw' => 47.0, 'units' => 2],
        ['type' => 'DC', 'kw' => 240.0, 'units' => 1],
    ]],
    'X separator' => ['7.4KWAC X 2 90KWDC X 1', [
        ['type' => 'AC', 'kw' => 7.4, 'units' => 2],
        ['type' => 'DC', 'kw' => 90.0, 'units' => 1],
    ]],
    'equals sign' => ['11kWac = 1 unit, 22kWac = 1 unit', [
        ['type' => 'AC', 'kw' => 11.0, 'units' => 1],
        ['type' => 'AC', 'kw' => 22.0, 'units' => 1],
    ]],
    'units first' => ['1 unit = 60 kWdc 2 unit = 11 kWac', [
        ['type' => 'DC', 'kw' => 60.0, 'units' => 1],
        ['type' => 'AC', 'kw' => 11.0, 'units' => 2],
    ]],
    'future note' => ['22kWac : 6 units 175kWdc: 2 units (1 unit for future)', [
        ['type' => 'AC', 'kw' => 22.0, 'units' => 6],
        ['type' => 'DC', 'kw' => 175.0, 'units' => 2],
    ]],
    'no kW unit' => ['50 DC : 1 unit 11 AC : 3 unit', [
        ['type' => 'DC', 'kw' => 50.0, 'units' => 1],
        ['type' => 'AC', 'kw' => 11.0, 'units' => 3],
    ]],
]);

it('returns null when the spec cannot be read', function (string $spec) {
    expect((new ChargerSpecParser)->parse($spec))->toBeNull();
})->with([
    'bracketed counts' => '22kWac (3) & 60kWac (2)',
    'no AC or DC' => '22.00 kW : 2 unit',
    'units first, no AC or DC' => '1 unit / 22.00kW',
    'letter o for zero' => "60.00kWdc : 1 unit\n22.ookWac : 1 unit",
    'W instead of kW' => '120Wdc : 1 unit',
    'trailing words' => '60.0kWdc : 1 unit : 2 petak',
    'empty' => '',
]);
