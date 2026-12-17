<?php

namespace App\Stats;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Explorer query: filters, search and sorting over the sites table, with the
 * cleaning flags (issue codes) of each row. Shared by the list and CSV export.
 */
final class SiteSearch
{
    public const SORTABLE = ['source_row', 'licence_no', 'holder_name', 'state', 'district', 'units', 'capacity_kw', 'valid_from'];

    public const COLUMNS = [
        'id', 'source_row', 'licence_no', 'holder_name', 'address', 'state', 'district',
        'charger_spec', 'units_ac', 'units_dc', 'capacity_kw', 'valid_from', 'valid_to',
        'bays_total', 'bays_ac', 'bays_dc',
    ];

    public function __construct(private readonly StatsView $view) {}

    /**
     * @param  array{q: string|null, state: string|null, district: string|null, holder: string|null, band: string|null, sort: string, dir: string}  $filters
     */
    public function query(array $filters): Builder
    {
        $query = DB::table($this->view->table())
            ->select(array_map(fn (string $c): string => "sites.{$c}", self::COLUMNS))
            ->selectRaw(
                "(select coalesce(jsonb_agg(distinct i.code), '[]'::jsonb) from import_issues i
                  where i.import_id = sites.import_id and i.source_row = sites.source_row) as flags"
            );

        foreach (['state', 'district'] as $column) {
            if ($filters[$column] !== null) {
                $query->whereRaw("upper(sites.{$column}) = upper(?)", [$filters[$column]]);
            }
        }

        if ($filters['holder'] !== null) {
            $query->where('sites.holder_name', $filters['holder']);
        }

        if ($filters['band'] !== null) {
            $case = PowerBand::caseSql("c->>'type'", "(c->>'kw')::numeric");
            $query->whereRaw("exists (select 1 from jsonb_array_elements(sites.chargers) c where {$case} = ?)", [$filters['band']]);
        }

        if ($filters['q'] !== null) {
            foreach (array_slice(preg_split('/\s+/', $filters['q']) ?: [], 0, 5) as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('sites.licence_no', 'ilike', $like)
                    ->orWhere('sites.holder_name', 'ilike', $like)
                    ->orWhere('sites.address', 'ilike', $like)
                    ->orWhere('sites.district', 'ilike', $like));
            }
        }

        $direction = $filters['dir'] === 'desc' ? 'desc' : 'asc';
        $sort = in_array($filters['sort'], self::SORTABLE, true) ? $filters['sort'] : 'source_row';
        $expression = $sort === 'units' ? '(sites.units_ac + sites.units_dc)' : "sites.{$sort}";

        return $query
            ->orderByRaw("{$expression} {$direction} nulls last")
            ->orderBy('sites.source_row');
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'source_row' => (int) $row->source_row,
            'licence_no' => (string) $row->licence_no,
            'holder_name' => (string) $row->holder_name,
            'address' => (string) $row->address,
            'state' => (string) $row->state,
            'district' => (string) $row->district,
            'charger_spec' => (string) $row->charger_spec,
            'units' => (int) $row->units_ac + (int) $row->units_dc,
            'units_ac' => (int) $row->units_ac,
            'units_dc' => (int) $row->units_dc,
            'capacity_kw' => (float) $row->capacity_kw,
            'valid_from' => $row->valid_from,
            'valid_to' => $row->valid_to,
            'bays_total' => (int) $row->bays_total,
            'bays_ac' => (int) $row->bays_ac,
            'bays_dc' => (int) $row->bays_dc,
            'flags' => json_decode((string) $row->flags, true),
        ];
    }
}
