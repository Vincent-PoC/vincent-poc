<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;

class StatesController extends Controller
{
    /**
     * Sites, charger units, DC share and installed MW per state, largest first.
     * Sabah and Sarawak are listed in meta.states_not_covered, not as zero rows.
     */
    public function __invoke(DashboardStats $stats): JsonResponse
    {
        return response()->json([
            'data' => $stats->states(),
            'meta' => $stats->meta(),
        ]);
    }
}
