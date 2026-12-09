<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorsController extends Controller
{
    /**
     * Top licence holders by charger units (default) or installed kW, with
     * everyone else summed up in "others". Holder names are merged spellings.
     */
    public function __invoke(Request $request, DashboardStats $stats): JsonResponse
    {
        $validated = $request->validate([
            /** Rank by charger units or installed kW. */
            'by' => ['sometimes', 'string', 'in:units,kw'],
            /** Number of holders to list before "others". */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $by = ($validated['by'] ?? 'units') === 'kw' ? 'kw' : 'units';

        return response()->json([
            'data' => $stats->operators($by, (int) ($validated['limit'] ?? 10)),
            'meta' => $stats->meta(),
        ]);
    }
}
