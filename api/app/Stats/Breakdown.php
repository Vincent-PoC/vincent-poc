<?php

namespace App\Stats;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The public chart builder: one measure grouped by one dimension, with
 * optional state and power-band filters. Dimensions and measures come from
 * fixed lists, so every SQL fragment here is a constant. Computed in SQL and
 * cached per import, like the other stats.
 *
 * KPI rules hold: installed MW is the capacity column, never the spec text;
 * power bands come from the parsed spec and leave out spec_unparsed rows (so
 * only unit measures can be grouped by band); months leave out rows without a
 * valid start date (date_invalid).
 *
 * @phpstan-type Query array{by: string, measure: string, state: string|null, band: string|null, limit: int}
 */
final class Breakdown
{
    /** Dimensions: label for the UI and whether rows are ranked (top N + Other). */
    public const DIMENSIONS = [
        'state' => ['label' => 'State', 'ranked' => false],
        'district' => ['label' => 'District', 'ranked' => true],
        'holder' => ['label' => 'Licence holder', 'ranked' => true],
        'band' => ['label' => 'Power band', 'ranked' => false],
        'month' => ['label' => 'Licence start month', 'ranked' => false],
    ];

    /** Measures: SQL over sites (sum or count), and over band rows when allowed. */
    public const MEASURES = [
        'units' => ['label' => 'Charging units', 'sql' => 'sum(units_ac + units_dc)', 'band' => "sum((c->>'units')::int)"],
        'units_ac' => ['label' => 'AC units', 'sql' => 'sum(units_ac)', 'band' => "sum(case when c->>'type' = 'AC' then (c->>'units')::int else 0 end)"],
        'units_dc' => ['label' => 'DC units', 'sql' => 'sum(units_dc)', 'band' => "sum(case when c->>'type' = 'DC' then (c->>'units')::int else 0 end)"],
        'bays' => ['label' => 'Charging bays', 'sql' => 'sum(bays_ac + bays_dc)', 'band' => null],
        'bays_ac' => ['label' => 'AC bays', 'sql' => 'sum(bays_ac)', 'band' => null],
        'bays_dc' => ['label' => 'DC bays', 'sql' => 'sum(bays_dc)', 'band' => null],
        'installed_mw' => ['label' => 'Installed MW', 'sql' => 'sum(capacity_kw) / 1000', 'band' => null],
        'sites' => ['label' => 'Sites', 'sql' => 'count(*)', 'band' => null],
        'licences' => ['label' => 'Licences', 'sql' => 'count(distinct licence_no)', 'band' => null],
    ];

    public const DEFAULT_LIMIT = 15;

    public function __construct(private readonly CurrentImport $current, private readonly StatsView $view) {}

    /**
     * @param  Query  $q
     * @return array{by: string, measure: string, rows: list<array{key: string, label: string, value: float}>, other: array{groups: int, value: float}|null, total: float}
     */
    public function get(array $q): array
    {
        $key = 'breakdown:'.md5(json_encode($q, JSON_THROW_ON_ERROR));

        return $this->current->remember($key, function () use ($q): array {
            $rows = match ($q['by']) {
                'band' => $this->byBand($q),
                'month' => $this->byMonth($q),
                default => $this->byColumn($q),
            };

            $other = null;
            if (self::DIMENSIONS[$q['by']]['ranked'] && count($rows) > $q['limit']) {
                $rest = array_slice($rows, $q['limit']);
                $rows = array_slice($rows, 0, $q['limit']);
                $other = ['groups' => count($rest), 'value' => $this->round(array_sum(array_column($rest, 'value')), $q['measure'])];
            }

            return [
                'by' => $q['by'],
                'measure' => $q['measure'],
                'rows' => $rows,
                'other' => $other,
                'total' => $this->total($q),
            ];
        });
    }

    /**
     * @param  Query  $q
     * @return list<array{key: string, label: string, value: float}>
     */
    private function byColumn(array $q): array
    {
        $measure = $this->measureSql($q['measure']);
        $query = $this->filtered($q);

        if ($q['by'] === 'district') {
            // District names repeat across states: group by both.
            $query->selectRaw("state, district, {$measure} as value")->groupBy('state', 'district');
        } else {
            $column = $q['by'] === 'holder' ? 'holder_name' : 'state';
            $query->selectRaw("{$column} as name, {$measure} as value")->groupBy($column);
        }

        return $query->orderByRaw('value desc')->orderByRaw($q['by'] === 'district' ? 'state, district' : 'name')
            ->get()
            ->map(function (object $row) use ($q): array {
                $name = $q['by'] === 'district' ? "{$row->district}|{$row->state}" : (string) $row->name;
                $label = $q['by'] === 'district' ? $row->district.($q['state'] === null ? " ({$row->state})" : '') : (string) $row->name;

                return ['key' => $name, 'label' => (string) $label, 'value' => $this->round((float) $row->value, $q['measure'])];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Query  $q
     * @return list<array{key: string, label: string, value: float}>
     */
    private function byBand(array $q): array
    {
        $case = PowerBand::caseSql("c->>'type'", "(c->>'kw')::numeric");
        $measure = self::MEASURES[$q['measure']]['band'];

        $values = $this->filtered($q, withBand: false)
            ->crossJoin(DB::raw('jsonb_array_elements(sites.chargers) as c'))
            ->where('spec_parsed', true)
            ->when($q['band'] !== null, fn (Builder $b) => $b->whereRaw("{$case} = ?", [$q['band']]))
            ->selectRaw("{$case} as band, {$measure} as value")
            ->groupBy('band')
            ->pluck('value', 'band');

        // AC or DC units: only that type's bands (the others would all be zero).
        $type = ['units_ac' => 'AC', 'units_dc' => 'DC'][$q['measure']] ?? null;
        $bands = array_filter(PowerBand::BANDS, fn (array $b): bool => ($q['band'] === null || $b['key'] === $q['band'])
            && ($type === null || $b['type'] === $type));

        return array_values(array_map(fn (array $b): array => [
            'key' => $b['key'],
            'label' => "{$b['type']} {$b['label']}",
            'value' => (float) ($values[$b['key']] ?? 0),
        ], $bands));
    }

    /**
     * @param  Query  $q
     * @return list<array{key: string, label: string, value: float}>
     */
    private function byMonth(array $q): array
    {
        $measure = $this->measureSql($q['measure']);
        $monthly = $this->filtered($q)
            ->whereNotNull('valid_from')
            ->selectRaw("to_char(date_trunc('month', valid_from), 'YYYY-MM') as month, {$measure} as value")
            ->groupBy('month')
            ->orderBy('month')
            ->pluck('value', 'month');

        if ($monthly->isEmpty()) {
            return [];
        }

        // Fill empty months, so a line over time has no misleading jumps.
        $rows = [];
        $month = new \DateTimeImmutable($monthly->keys()->first().'-01');
        $last = new \DateTimeImmutable($monthly->keys()->last().'-01');
        while ($month <= $last) {
            $key = $month->format('Y-m');
            $rows[] = ['key' => $key, 'label' => $key, 'value' => $this->round((float) ($monthly[$key] ?? 0), $q['measure'])];
            $month = $month->modify('+1 month');
        }

        return $rows;
    }

    /**
     * The measure over every row matching the filters (the 100 % for shares).
     *
     * @param  Query  $q
     */
    private function total(array $q): float
    {
        if ($q['by'] === 'band') {
            $case = PowerBand::caseSql("c->>'type'", "(c->>'kw')::numeric");

            return (float) $this->filtered($q, withBand: false)
                ->crossJoin(DB::raw('jsonb_array_elements(sites.chargers) as c'))
                ->where('spec_parsed', true)
                ->when($q['band'] !== null, fn (Builder $b) => $b->whereRaw("{$case} = ?", [$q['band']]))
                ->selectRaw(self::MEASURES[$q['measure']]['band'].' as value')
                ->value('value');
        }

        $query = $this->filtered($q);
        if ($q['by'] === 'month') {
            $query->whereNotNull('valid_from');
        }

        return $this->round((float) $query->selectRaw($this->measureSql($q['measure']).' as value')->value('value'), $q['measure']);
    }

    /** @param  Query  $q */
    private function filtered(array $q, bool $withBand = true): Builder
    {
        $query = DB::table($this->view->table());
        if ($q['state'] !== null) {
            $query->whereRaw('upper(state) = upper(?)', [$q['state']]);
        }
        if ($withBand && $q['band'] !== null) {
            // Sites with at least one charger in the band (as in the Explorer).
            $case = PowerBand::caseSql("c->>'type'", "(c->>'kw')::numeric");
            $query->whereRaw("exists (select 1 from jsonb_array_elements(sites.chargers) c where {$case} = ?)", [$q['band']]);
        }

        return $query;
    }

    private function round(float $value, string $measure): float
    {
        return round($value, $measure === 'installed_mw' ? 2 : 0);
    }

    /** A measure's SQL; licences follow the view (every row in `st`). */
    private function measureSql(string $measure): string
    {
        return $measure === 'licences' ? $this->view->licencesSql() : self::MEASURES[$measure]['sql'];
    }
}
