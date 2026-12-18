<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;

class OverviewController extends Controller
{
    /**
     * Headline KPIs.
     *
     * sites = rows after removing exact duplicates; licences = distinct normalised
     * licence numbers (every row with ?view=st); units = AC + DC columns; installed_mw = capacity column / 1000.
     * Sabah and Sarawak are not in the data (meta.states_not_covered).
     */
    public function __invoke(DashboardStats $stats): JsonResponse
    {
        return response()->json([
            'data' => $stats->kpis(),
            'meta' => $stats->meta(),
        ]);
    }
}
