<?php

namespace App\Support;

final class Csv
{
    /**
     * One cell of a CSV download. Text starting with = + - @ would run as a
     * formula in a spreadsheet: prefix it with an apostrophe (CSV injection).
     */
    public static function cell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
