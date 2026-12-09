<?php

namespace App\Cleaning\Rules;

use App\Cleaning\ChargerSpecParser;
use App\Cleaning\Issue;
use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;

/**
 * spec_unparsed: the charger spec text is parsed into (type, kW, units) entries
 * for the power bands. A row is flagged, and kept out of the bands, when the text
 * cannot be parsed or when its AC/DC unit counts disagree with the AC and DC
 * columns. Unit counts and installed MW always come from the columns.
 */
final class SpecParseRule implements RowRule
{
    public function __construct(private readonly ChargerSpecParser $parser = new ChargerSpecParser) {}

    public function apply(SiteRecord $record): array
    {
        $spec = $record->raw['charger_spec'] ?? '';
        $chargers = $this->parser->parse($spec);

        if ($chargers === null) {
            return [new Issue(IssueCode::SpecUnparsed, 'Charger spec cannot be parsed', [
                'reason' => 'format',
                'spec' => $spec,
            ])];
        }

        $ac = $dc = 0;
        foreach ($chargers as $charger) {
            $charger['type'] === 'AC' ? $ac += $charger['units'] : $dc += $charger['units'];
        }

        $columnAc = $record->int('units_ac');
        $columnDc = $record->int('units_dc');
        if ($ac !== $columnAc || $dc !== $columnDc) {
            return [new Issue(
                IssueCode::SpecUnparsed,
                "Charger spec lists AC {$ac} / DC {$dc} units but the columns say AC {$columnAc} / DC {$columnDc}",
                ['reason' => 'units_mismatch', 'spec' => $spec, 'spec_ac' => $ac, 'spec_dc' => $dc, 'ac' => $columnAc, 'dc' => $columnDc],
            )];
        }

        $record->chargers = $chargers;
        $record->specParsed = true;
        $record->specKw = round(array_sum(array_map(fn (array $c): float => $c['kw'] * $c['units'], $chargers)), 2);

        return [];
    }
}
