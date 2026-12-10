<?php

use App\Import\StateName;

it('splits Wilayah Persekutuan into Kuala Lumpur and Putrajaya by district', function (string $district, string $expected) {
    expect(StateName::resolve('WILAYAH PERSEKUTUAN', $district))->toBe($expected);
})->with([
    ['PUTRAJAYA', 'PUTRAJAYA'],
    [' putrajaya ', 'PUTRAJAYA'],
    ['KUALA LUMPUR', 'KUALA LUMPUR'],
    ['BANGSAR', 'KUALA LUMPUR'],
    ['AMPANG', 'KUALA LUMPUR'],
]);

it('normalises case and spacing of the source state', function () {
    expect(StateName::resolve('wilayah  persekutuan', 'PUTRAJAYA'))->toBe('PUTRAJAYA')
        ->and(StateName::resolve(' selangor ', 'PETALING JAYA'))->toBe('SELANGOR')
        ->and(StateName::resolve('Pulau Pinang', 'GEORGE TOWN'))->toBe('PULAU PINANG');
});
