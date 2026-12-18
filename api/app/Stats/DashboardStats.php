<?php

namespace App\Stats;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Aggregations behind the Overview and Map pages. Everything is computed in
 * SQL over the sites table (which only holds the latest import) and cached per
 * import, so a new import is picked up without explicit invalidation.
 */
final class DashboardStats
{
    public function __construct(private readonly CurrentImport $current, private readonly StatsView $view) {}

    /**
     * @return array{import_id: int|null, imported_at: string|null, states_not_covered: list<string>, view: string}
     */
    public function meta(): array
    {
        return $this->current->meta();
    }

    /**
     * @return array{sites: int, licences: int, units: int, units_ac: int, units_dc: int, dc_share_pct: float, bays: int, bays_ac: int, bays_dc: int, installed_mw: float, holders: int, states: int}
     */
    public function kpis(): array
    {
        return $this->cached('kpis', function (): array {
            $row = DB::table($this->view->table())->selectRaw(
                'count(*) as sites, '.$this->view->licencesSql().' as licences,
                 coalesce(sum(units_ac), 0) as units_ac, coalesce(sum(units_dc), 0) as units_dc,
                 coalesce(sum(bays_ac), 0) as bays_ac, coalesce(sum(bays_dc), 0) as bays_dc,
                 coalesce(sum(capacity_kw), 0) as capacity_kw,
                 count(distinct holder_name) as holders, count(distinct state) as states'
            )->first();

            $ac = (int) $row->units_ac;
            $dc = (int) $row->units_dc;

            return [
                'sites' => (int) $row->sites,
                'licences' => (int) $row->licences,
                'units' => $ac + $dc,
                'units_ac' => $ac,
                'units_dc' => $dc,
                'dc_share_pct' => $this->pct($dc, $ac + $dc),
                'bays' => (int) $row->bays_ac + (int) $row->bays_dc,
                'bays_ac' => (int) $row->bays_ac,
                'bays_dc' => (int) $row->bays_dc,
                'installed_mw' => round((float) $row->capacity_kw / 1000, 2),
                'holders' => (int) $row->holders,
                'states' => (int) $row->states,
            ];
        });
    }

    /**
     * @return list<array{state: string, sites: int, licences: int, units: int, units_ac: int, units_dc: int, dc_share_pct: float, bays: int, bays_ac: int, bays_dc: int, installed_mw: float}>
     */
    public function states(): array
    {
        return $this->cached('states', fn (): array => DB::table($this->view->table())
            ->selectRaw(
                'state, count(*) as sites, '.$this->view->licencesSql().' as licences,
                 sum(units_ac) as units_ac, sum(units_dc) as units_dc,
                 sum(bays_ac) as bays_ac, sum(bays_dc) as bays_dc, sum(capacity_kw) as capacity_kw'
            )
            ->groupBy('state')
            ->orderByRaw('sum(units_ac + units_dc) desc, state')
            ->get()
            ->map(fn (object $row): array => [
                'state' => (string) $row->state,
                'sites' => (int) $row->sites,
                'licences' => (int) $row->licences,
                'units' => (int) $row->units_ac + (int) $row->units_dc,
                'units_ac' => (int) $row->units_ac,
                'units_dc' => (int) $row->units_dc,
                'dc_share_pct' => $this->pct((int) $row->units_dc, (int) $row->units_ac + (int) $row->units_dc),
                'bays' => (int) $row->bays_ac + (int) $row->bays_dc,
                'bays_ac' => (int) $row->bays_ac,
                'bays_dc' => (int) $row->bays_dc,
                'installed_mw' => round((float) $row->capacity_kw / 1000, 2),
            ])
            ->values()
            ->all());
    }

    /**
     * Top licence holders by charger units or installed kW, with the rest
     * summed up as "others" so shares add up to 100 %.
     *
     * @param  'units'|'kw'  $by
     * @return array{by: string, total: float, top: list<array{holder_name: string, sites: int, units: int, units_ac: int, units_dc: int, installed_kw: float, share_pct: float}>, others: array{holders: int, sites: int, units: int, units_ac: int, units_dc: int, installed_kw: float, share_pct: float}}
     */
    public function operators(string $by, int $limit): array
    {
        return $this->cached("operators:{$by}:{$limit}", function () use ($by, $limit): array {
            $measure = $by === 'kw' ? 'sum(capacity_kw)' : 'sum(units_ac + units_dc)';

            $rows = DB::table($this->view->table())
                ->selectRaw('holder_name, count(*) as sites, sum(units_ac + units_dc) as units, sum(units_ac) as units_ac, sum(units_dc) as units_dc, sum(capacity_kw) as installed_kw')
                ->groupBy('holder_name')
                ->orderByRaw("{$measure} desc, holder_name")
                ->get();

            $value = fn (object $row): float => $by === 'kw' ? (float) $row->installed_kw : (float) $row->units;
            $total = $rows->sum($value);

            $holder = fn (object $row): array => [
                'holder_name' => (string) $row->holder_name,
                'sites' => (int) $row->sites,
                'units' => (int) $row->units,
                'units_ac' => (int) $row->units_ac,
                'units_dc' => (int) $row->units_dc,
                'installed_kw' => round((float) $row->installed_kw, 2),
                'share_pct' => $this->pct($value($row), $total),
            ];

            $rest = $rows->slice($limit);

            return [
                'by' => $by,
                'total' => round($total, 2),
                'top' => $rows->take($limit)->map($holder)->values()->all(),
                'others' => [
                    'holders' => $rest->count(),
                    'sites' => (int) $rest->sum('sites'),
                    'units' => (int) $rest->sum('units'),
                    'units_ac' => (int) $rest->sum('units_ac'),
                    'units_dc' => (int) $rest->sum('units_dc'),
                    'installed_kw' => round((float) $rest->sum('installed_kw'), 2),
                    'share_pct' => $this->pct($rest->sum($value), $total),
                ],
            ];
        });
    }

    /**
     * Charger units per power band, from the parsed spec. Rows flagged
     * spec_unparsed are left out; their units are reported separately.
     *
     * @return array{bands: list<array{key: string, type: string, label: string, units: int, share_pct: float}>, banded_units: int, unbanded_units: int}
     */
    public function powerBands(): array
    {
        return $this->cached('power-bands', function (): array {
            $case = PowerBand::caseSql("c->>'type'", "(c->>'kw')::numeric");

            $units = DB::table($this->view->table())
                ->crossJoin(DB::raw('jsonb_array_elements(sites.chargers) as c'))
                ->where('spec_parsed', true)
                ->selectRaw("{$case} as band, sum((c->>'units')::int) as units")
                ->groupBy('band')
                ->pluck('units', 'band');

            $banded = (int) $units->sum();
            $unbanded = (int) DB::table($this->view->table())->where('spec_parsed', false)->sum(DB::raw('units_ac + units_dc'));

            return [
                'bands' => array_map(fn (array $band): array => [
                    'key' => $band['key'],
                    'type' => $band['type'],
                    'label' => $band['label'],
                    'units' => (int) ($units[$band['key']] ?? 0),
                    'share_pct' => $this->pct((int) ($units[$band['key']] ?? 0), $banded),
                ], PowerBand::BANDS),
                'banded_units' => $banded,
                'unbanded_units' => $unbanded,
            ];
        });
    }

    /**
     * New licences per month (by validity start date), with empty months
     * filled in. Rows flagged date_invalid have no start date and are left out.
     *
     * @return list<array{month: string, sites: int, units: int}>
     */
    public function trend(): array
    {
        $from = $this->view->from();

        return $this->cached('trend', fn (): array => collect(DB::select(<<<SQL
            with monthly as (
                select date_trunc('month', valid_from) as month, count(*) as sites, sum(units_ac + units_dc) as units
                from {$from} where valid_from is not null group by 1
            ),
            months as (
                select generate_series(min(month), max(month), interval '1 month') as month from monthly
            )
            select to_char(m.month, 'YYYY-MM') as month, coalesce(monthly.sites, 0) as sites, coalesce(monthly.units, 0) as units
            from months m left join monthly on monthly.month = m.month
            order by m.month
            SQL))
            ->map(fn (object $row): array => [
                'month' => (string) $row->month,
                'sites' => (int) $row->sites,
                'units' => (int) $row->units,
            ])
            ->all());
    }

    private function pct(float|int $part, float|int $total): float
    {
        return $total > 0 ? round($part / $total * 100, 1) : 0.0;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    private function cached(string $key, Closure $compute): mixed
    {
        return $this->current->remember($key, $compute);
    }
}
