<?php

namespace App\Import;

use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;

/**
 * Compares a staged import with the live one, so the admin can review a new
 * export before it replaces the data: the headline numbers before and after,
 * units per state, licences added, removed and changed, and warnings when the
 * new file looks wrong (much less data, a state gone, a lower health score).
 * Warnings never block: the admin decides.
 *
 * Licences are compared by licence number, with their rows summed: one licence
 * can cover several rows (see duplicate_licence).
 */
final class ImportComparison
{
    /** A fall of more than this share in rows, units or MW is a warning. */
    public const DROP_WARNING_PCT = 10.0;

    /** More than this share of the live licences missing from the new file is a warning. */
    public const REMOVED_WARNING_PCT = 5.0;

    /** A health score this many points lower is a warning. */
    public const HEALTH_WARNING_POINTS = 5.0;

    /** Each list (added, removed, changed) keeps this many licences; the counts are complete. */
    public const LIST_LIMIT = 100;

    /**
     * @return array<string, mixed>
     */
    public function compare(ImportBatch $staged, ?ImportBatch $live): array
    {
        $after = $this->totals($staged);
        $after['health_score'] = $staged->health_score === null ? null : (float) $staged->health_score;

        if ($live === null) {
            return [
                'against_import_id' => null,
                'totals' => $this->pairs(null, $after),
                'states' => $this->states($staged->id, null),
                'licences' => ['added' => $after['licences'], 'removed' => 0, 'changed' => 0, 'unchanged' => 0],
                'added' => [],
                'removed' => [],
                'changed' => [],
                'warnings' => [],
            ];
        }

        $before = $this->totals($live);
        $before['health_score'] = $live->health_score === null ? null : (float) $live->health_score;
        $states = $this->states($staged->id, $live->id);
        $diff = $this->licenceDiff($staged->id, $live->id);

        $counts = [
            'added' => count($diff['added']),
            'removed' => count($diff['removed']),
            'changed' => count($diff['changed']),
        ];
        $counts['unchanged'] = $after['licences'] - $counts['added'] - $counts['changed'];

        return [
            'against_import_id' => $live->id,
            'totals' => $this->pairs($before, $after),
            'states' => $states,
            'licences' => $counts,
            'added' => array_slice($diff['added'], 0, self::LIST_LIMIT),
            'removed' => array_slice($diff['removed'], 0, self::LIST_LIMIT),
            'changed' => array_slice($diff['changed'], 0, self::LIST_LIMIT),
            'warnings' => $this->warnings($before, $after, $states, $counts['removed']),
        ];
    }

    /**
     * @return array{rows: int, licences: int, units: int, installed_mw: float, holders: int}
     */
    private function totals(ImportBatch $batch): array
    {
        $row = DB::table('site_rows')
            ->where('import_id', $batch->id)
            ->selectRaw('count(*) as rows, count(distinct licence_no) as licences, coalesce(sum(units_ac + units_dc), 0) as units,
                coalesce(sum(capacity_kw), 0) / 1000 as installed_mw, count(distinct holder_name) as holders')
            ->first();

        return [
            'rows' => (int) $row->rows,
            'licences' => (int) $row->licences,
            'units' => (int) $row->units,
            'installed_mw' => round((float) $row->installed_mw, 2),
            'holders' => (int) $row->holders,
        ];
    }

    /**
     * @param  array<string, int|float|null>|null  $before
     * @param  array<string, int|float|null>  $after
     * @return array<string, array{before: int|float|null, after: int|float|null}>
     */
    private function pairs(?array $before, array $after): array
    {
        $pairs = [];
        foreach ($after as $key => $value) {
            $pairs[$key] = ['before' => $before[$key] ?? null, 'after' => $value];
        }

        return $pairs;
    }

    /**
     * Units per state in both imports, largest first.
     *
     * @return list<array{state: string, before: int|null, after: int}>
     */
    private function states(int $stagedId, ?int $liveId): array
    {
        $rows = DB::table('site_rows')
            ->whereIn('import_id', array_filter([$stagedId, $liveId]))
            ->groupBy('state')
            ->selectRaw('state,
                sum(case when import_id = ? then units_ac + units_dc else 0 end) as after,
                sum(case when import_id = ? then units_ac + units_dc else 0 end) as before', [$stagedId, $liveId ?? 0])
            ->orderByRaw('after desc, state')
            ->get();

        return $rows->map(fn (object $row): array => [
            'state' => (string) $row->state,
            'before' => $liveId === null ? null : (int) $row->before,
            'after' => (int) $row->after,
        ])->values()->all();
    }

    /**
     * @return array{added: list<array<string, mixed>>, removed: list<array<string, mixed>>, changed: list<array<string, mixed>>}
     */
    private function licenceDiff(int $stagedId, int $liveId): array
    {
        $rows = DB::select(<<<'SQL'
            with live as (
                select licence_no, string_agg(distinct holder_name, ' / ' order by holder_name) as holder_name,
                       string_agg(distinct state, ' / ' order by state) as state, count(*) as rows,
                       sum(units_ac + units_dc) as units, sum(capacity_kw) as capacity_kw
                from site_rows where import_id = :live group by licence_no
            ), staged as (
                select licence_no, string_agg(distinct holder_name, ' / ' order by holder_name) as holder_name,
                       string_agg(distinct state, ' / ' order by state) as state, count(*) as rows,
                       sum(units_ac + units_dc) as units, sum(capacity_kw) as capacity_kw
                from site_rows where import_id = :staged group by licence_no
            )
            select coalesce(s.licence_no, l.licence_no) as licence_no,
                   l.holder_name as before_holder_name, s.holder_name as after_holder_name,
                   l.state as before_state, s.state as after_state,
                   l.rows as before_rows, s.rows as after_rows,
                   l.units as before_units, s.units as after_units,
                   l.capacity_kw as before_capacity_kw, s.capacity_kw as after_capacity_kw
            from staged s full join live l on l.licence_no = s.licence_no
            where s.licence_no is null or l.licence_no is null
               or (s.holder_name, s.state, s.rows, s.units, s.capacity_kw)
                  is distinct from (l.holder_name, l.state, l.rows, l.units, l.capacity_kw)
            order by 1
            SQL, ['live' => $liveId, 'staged' => $stagedId]);

        $fields = ['holder_name', 'state', 'rows', 'units', 'capacity_kw'];
        $diff = ['added' => [], 'removed' => [], 'changed' => []];

        foreach ($rows as $row) {
            $before = $this->side($row, 'before_', $fields);
            $after = $this->side($row, 'after_', $fields);

            if ($before['holder_name'] === null) {
                $diff['added'][] = ['licence_no' => $row->licence_no] + $after;
            } elseif ($after['holder_name'] === null) {
                $diff['removed'][] = ['licence_no' => $row->licence_no] + $before;
            } else {
                $changes = [];
                foreach ($fields as $field) {
                    if ($before[$field] !== $after[$field]) {
                        $changes[] = ['field' => $field, 'before' => $before[$field], 'after' => $after[$field]];
                    }
                }
                $diff['changed'][] = ['licence_no' => $row->licence_no, 'changes' => $changes];
            }
        }

        return $diff;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string|int|float|null>
     */
    private function side(object $row, string $prefix, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $row->{$prefix.$field};
            $values[$field] = match (true) {
                $value === null => null,
                $field === 'capacity_kw' => round((float) $value, 2),
                in_array($field, ['rows', 'units'], true) => (int) $value,
                default => (string) $value,
            };
        }

        return $values;
    }

    /**
     * @param  array<string, int|float|null>  $before
     * @param  array<string, int|float|null>  $after
     * @param  list<array{state: string, before: int|null, after: int}>  $states
     * @return list<array{code: string, message: string}>
     */
    private function warnings(array $before, array $after, array $states, int $removed): array
    {
        $warnings = [];

        foreach (['rows' => 'rows', 'units' => 'charging units', 'installed_mw' => 'installed MW'] as $key => $label) {
            $drop = $this->dropPct((float) $before[$key], (float) $after[$key]);
            if ($drop > self::DROP_WARNING_PCT) {
                $warnings[] = [
                    'code' => "{$key}_dropped",
                    'message' => sprintf(
                        'The new file has %.1f%% fewer %s than the live data (%s → %s)',
                        $drop, $label, $this->number($key, (float) $before[$key]), $this->number($key, (float) $after[$key]),
                    ),
                ];
            }
        }

        if ($before['licences'] > 0 && $removed / $before['licences'] * 100 > self::REMOVED_WARNING_PCT) {
            $warnings[] = [
                'code' => 'licences_removed',
                'message' => sprintf('%s licences in the live data are not in the new file (%.1f%%)', number_format($removed), $removed / $before['licences'] * 100),
            ];
        }

        $gone = array_values(array_map(
            fn (array $state): string => ucwords(mb_strtolower($state['state'])),
            array_filter($states, fn (array $state): bool => ($state['before'] ?? 0) > 0 && $state['after'] === 0),
        ));
        if ($gone) {
            $warnings[] = [
                'code' => 'state_missing',
                'message' => 'No charging units in the new file for: '.implode(', ', $gone),
            ];
        }

        if ($before['health_score'] !== null && $after['health_score'] !== null
            && $before['health_score'] - $after['health_score'] >= self::HEALTH_WARNING_POINTS) {
            $warnings[] = [
                'code' => 'health_dropped',
                'message' => sprintf('The Data Health Score falls from %.1f to %.1f', $before['health_score'], $after['health_score']),
            ];
        }

        return $warnings;
    }

    /** 2513 → "2,513"; installed MW keeps two decimals. */
    private function number(string $key, float $value): string
    {
        return $key === 'installed_mw' ? number_format($value, 2) : number_format($value);
    }

    private function dropPct(float $before, float $after): float
    {
        return $before > 0 ? max(0.0, ($before - $after) / $before * 100) : 0.0;
    }
}
