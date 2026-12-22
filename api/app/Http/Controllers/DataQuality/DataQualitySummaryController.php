<?php

namespace App\Http\Controllers\DataQuality;

use App\Cleaning\IssueCode;
use App\Http\Controllers\Controller;
use App\Stats\CurrentImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DataQualitySummaryController extends Controller
{
    /**
     * Data Health Score and the number of rows each cleaning rule touched in
     * the latest import. The score is the share of source rows with no
     * flagged (unfixed) issue; "fixed" rules do not lower it.
     */
    public function __invoke(CurrentImport $current): JsonResponse
    {
        $batch = $current->batch();
        $counts = $batch->issue_counts ?? [];

        // How the dashboard's units (Cleaned data) add up to the source's, which
        // counts every row as exported: Original data (sites_as_reported).
        $sum = 'count(*) as rows, coalesce(sum(units_ac), 0) as units_ac, coalesce(sum(units_dc), 0) as units_dc';
        $empty = (object) ['rows' => 0, 'units_ac' => 0, 'units_dc' => 0];
        // The exact duplicates, each counted again with the values of the row it repeats.
        $duplicates = $batch === null ? $empty : DB::selectOne("select {$sum} from sites_as_reported where reported_copy");
        // Rows an admin left out, as exported (App\Import\OriginalRows).
        $excluded = $batch === null ? $empty : DB::selectOne(
            "select {$sum} from original_site_rows o
             where o.import_id = ? and exists (select 1 from import_issues i where i.import_id = o.import_id and i.source_row = o.source_row and i.code = ?)",
            [$batch->id, IssueCode::RowExcluded->value],
        );
        // Rows an admin corrected: their units as exported minus as corrected.
        $corrected = $batch === null ? $empty : DB::selectOne(
            'select count(*) as rows, coalesce(sum(o.units_ac - s.units_ac), 0) as units_ac, coalesce(sum(o.units_dc - s.units_dc), 0) as units_dc
             from original_site_rows o join site_rows s on s.import_id = o.import_id and s.source_row = o.source_row
             where o.import_id = ?',
            [$batch->id],
        );
        // Rows an admin added: not in the export.
        $added = $batch === null ? $empty : DB::selectOne(
            "select {$sum} from sites s
             where exists (select 1 from import_issues i where i.import_id = s.import_id and i.source_row = s.source_row and i.code = ?)",
            [IssueCode::RowAdded->value],
        );
        $part = fn (object $r): array => ['rows' => (int) $r->rows, 'units_ac' => (int) $r->units_ac, 'units_dc' => (int) $r->units_dc];
        $imported = DB::selectOne('select coalesce(sum(units_ac), 0) as units_ac, coalesce(sum(units_dc), 0) as units_dc from sites');

        return response()->json([
            'data' => [
                'health_score' => $batch?->health_score === null ? null : (float) $batch->health_score,
                'rows_read' => $batch->rows_read ?? 0,
                'rows_imported' => $batch->rows_imported ?? 0,
                'reconciliation' => [
                    'imported' => ['units_ac' => (int) $imported->units_ac, 'units_dc' => (int) $imported->units_dc],
                    'duplicates' => $part($duplicates),
                    'excluded' => $part($excluded),
                    'corrected' => $part($corrected),
                    'added' => $part($added),
                ],
                'rules' => array_map(fn (IssueCode $code): array => [
                    'code' => $code->value,
                    'kind' => $code->isFixed() ? 'fixed' : 'flagged',
                    'rows' => (int) ($counts[$code->value] ?? 0),
                    'description' => $code->description(),
                ], IssueCode::cases()),
            ],
            'meta' => $current->meta(),
        ]);
    }
}
