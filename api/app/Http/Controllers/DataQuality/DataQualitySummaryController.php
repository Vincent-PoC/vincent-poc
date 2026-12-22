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

        // Units in the rows left out as exact duplicates (each repeats an earlier,
        // imported row), so the totals can be reconciled with the source, which
        // counts every row.
        $duplicates = $batch === null ? null : DB::selectOne(
            "select count(*) as rows, coalesce(sum(s.units_ac), 0) as units_ac, coalesce(sum(s.units_dc), 0) as units_dc
             from import_issues i
             join site_rows s on s.import_id = i.import_id and s.source_row = (i.context->>'duplicate_of_row')::int
             where i.import_id = ? and i.code = ?",
            [$batch->id, IssueCode::ExactDuplicate->value],
        );
        // Rows an admin left out, kept whole (App\Import\ExcludedRows): the source counts them too.
        $excluded = $batch === null ? null : DB::selectOne(
            'select count(*) as rows, coalesce(sum(units_ac), 0) as units_ac, coalesce(sum(units_dc), 0) as units_dc
             from excluded_site_rows where import_id = ?',
            [$batch->id],
        );
        $imported = DB::selectOne('select coalesce(sum(units_ac), 0) as units_ac, coalesce(sum(units_dc), 0) as units_dc from sites');

        return response()->json([
            'data' => [
                'health_score' => $batch?->health_score === null ? null : (float) $batch->health_score,
                'rows_read' => $batch->rows_read ?? 0,
                'rows_imported' => $batch->rows_imported ?? 0,
                'reconciliation' => [
                    'imported' => ['units_ac' => (int) $imported->units_ac, 'units_dc' => (int) $imported->units_dc],
                    'duplicates' => [
                        'rows' => (int) ($duplicates->rows ?? 0),
                        'units_ac' => (int) ($duplicates->units_ac ?? 0),
                        'units_dc' => (int) ($duplicates->units_dc ?? 0),
                    ],
                    'excluded' => [
                        'rows' => (int) ($excluded->rows ?? 0),
                        'units_ac' => (int) ($excluded->units_ac ?? 0),
                        'units_dc' => (int) ($excluded->units_dc ?? 0),
                    ],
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
