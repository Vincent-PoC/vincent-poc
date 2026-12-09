<?php

namespace App\Cleaning;

/**
 * Parses the free-text charger spec column, e.g. "360kW DC : 1 unit\n22kW AC : 2 unit".
 *
 * Accepted entry shapes (case-insensitive, any separator between entries):
 *   <kW>[kW] <AC|DC> [: = - x ::] [x] <n> [unit|units|uni]   "22kWac - 2 unit", "11KWAC X 3"
 *   <n> unit(s) [= : / x] <kW>[kW] <AC|DC>                    "1 unit = 60 kWdc"
 *
 * The whole text must be made of such entries. Anything else, such as an entry
 * without AC/DC ("22.00 kW : 2 unit") or "22kWac (3)", returns null.
 */
final class ChargerSpecParser
{
    private const FORWARD = '/(\d+(?:\.\d+)?)\s*(?:kw)?\s*(ac|dc)\b\s*(?:[:=\-x]+\s*)?(?:x\s*)?(\d+)\s*(?:units?\b|uni\b)?/i';

    private const REVERSE = '/(\d+)\s*units?\s*[:=\/x]\s*(\d+(?:\.\d+)?)\s*(?:kw)?\s*(ac|dc)\b/i';

    private const FUTURE_NOTE = '/\(\s*\d+\s*units?\s+for\s+future\s*\)/i';

    private const SEPARATORS = '/[\s,&;+\/:\-]+/';

    /**
     * @return list<array{type: 'AC'|'DC', kw: float, units: int}>|null
     */
    public function parse(string $spec): ?array
    {
        $text = trim((string) preg_replace(self::FUTURE_NOTE, ' ', $spec));
        if ($text === '') {
            return null;
        }

        return $this->parseWith($text, self::FORWARD, kw: 1, type: 2, units: 3)
            ?? $this->parseWith($text, self::REVERSE, kw: 2, type: 3, units: 1);
    }

    /**
     * @return list<array{type: 'AC'|'DC', kw: float, units: int}>|null
     */
    private function parseWith(string $text, string $pattern, int $kw, int $type, int $units): ?array
    {
        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $leftover = (string) preg_replace([$pattern, self::SEPARATORS], '', $text);
        if ($leftover !== '') {
            return null;
        }

        $entries = [];
        foreach ($matches as $match) {
            $entries[] = [
                'type' => strtoupper($match[$type]) === 'AC' ? 'AC' : 'DC',
                'kw' => (float) $match[$kw],
                'units' => (int) $match[$units],
            ];
        }

        return $entries;
    }
}
