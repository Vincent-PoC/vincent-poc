<?php

namespace App\Http\Controllers\DataQuality;

use App\Cleaning\IssueCode;
use App\Http\Controllers\Controller;
use App\Stats\CurrentImport;
use Illuminate\Http\JsonResponse;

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

        return response()->json([
            'data' => [
                'health_score' => $batch?->health_score === null ? null : (float) $batch->health_score,
                'rows_read' => $batch->rows_read ?? 0,
                'rows_imported' => $batch->rows_imported ?? 0,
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
