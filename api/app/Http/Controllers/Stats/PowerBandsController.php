<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;

class PowerBandsController extends Controller
{
    /**
     * Charger units per power band (AC ≤ 7.4 / 11 / 22 / > 22 kW; DC < 50 /
     * 50–89 / 90–180 / > 180 kW), from the parsed spec text. Rows flagged
     * spec_unparsed are excluded and their units counted in unbanded_units.
     */
    public function __invoke(DashboardStats $stats): JsonResponse
    {
        return response()->json([
            'data' => $stats->powerBands(),
            'meta' => $stats->meta(),
        ]);
    }
}
