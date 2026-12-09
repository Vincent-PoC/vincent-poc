<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;

class TrendController extends Controller
{
    /**
     * New licences per month by validity start date, with empty months filled
     * in. Rows flagged date_invalid are excluded.
     */
    public function __invoke(DashboardStats $stats): JsonResponse
    {
        return response()->json([
            'data' => $stats->trend(),
            'meta' => $stats->meta(),
        ]);
    }
}
