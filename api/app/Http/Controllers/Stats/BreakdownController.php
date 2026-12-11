<?php

namespace App\Http\Controllers\Stats;

use App\Http\Controllers\Controller;
use App\Stats\Breakdown;
use App\Stats\DashboardStats;
use App\Stats\PowerBand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BreakdownController extends Controller
{
    /**
     * Chart builder: one measure grouped by one dimension, optionally filtered
     * by state and power band. District and licence holder are ranked: the top
     * `limit` groups, the rest summed up in `other`. Months are chronological
     * with empty months filled in; bands are in band order.
     */
    public function __invoke(Request $request, Breakdown $breakdown, DashboardStats $stats): JsonResponse
    {
        $validated = $request->validate([
            /** What to group by. */
            'by' => ['required', 'string', Rule::in(array_keys(Breakdown::DIMENSIONS))],
            /** What to add up. Power bands allow unit measures only. */
            'measure' => ['sometimes', 'string', Rule::in(array_keys(Breakdown::MEASURES))],
            /** Only this state. */
            'state' => ['sometimes', 'nullable', 'string', 'max:64'],
            /** Only sites with a charger in this power band. */
            'band' => ['sometimes', 'nullable', 'string', Rule::in(array_column(PowerBand::BANDS, 'key'))],
            /** Ranked dimensions: groups listed before "Other". */
            'limit' => ['sometimes', 'integer', 'min:3', 'max:30'],
        ]);

        $measure = $validated['measure'] ?? 'units';
        if ($validated['by'] === 'band' && Breakdown::MEASURES[$measure]['band'] === null) {
            return response()->json([
                'message' => 'Power bands come from the parsed charger description: group them by charging units, AC units or DC units.',
                'errors' => ['measure' => ['Power bands can only be measured in units.']],
            ], 422);
        }

        return response()->json([
            'data' => $breakdown->get([
                'by' => $validated['by'],
                'measure' => $measure,
                'state' => ($validated['state'] ?? null) ?: null,
                'band' => ($validated['band'] ?? null) ?: null,
                'limit' => (int) ($validated['limit'] ?? Breakdown::DEFAULT_LIMIT),
            ]),
            'meta' => $stats->meta(),
        ])->header('Cache-Control', 'public, max-age=300');
    }
}
