<?php

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Controller;
use App\Stats\CurrentImport;
use App\Stats\PowerBand;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SiteFiltersController extends Controller
{
    /**
     * Options for the Explorer filters: states, districts per state, licence
     * holders (merged names) with their site counts, and power bands.
     */
    public function __invoke(CurrentImport $current): JsonResponse
    {
        $data = $current->remember('site-filters', fn (): array => [
            'states' => DB::table('sites')->distinct()->orderBy('state')->pluck('state')->all(),
            'districts' => DB::table('sites')
                ->select('state', 'district')->distinct()
                ->orderBy('state')->orderBy('district')
                ->get()
                ->map(fn (object $row): array => ['state' => (string) $row->state, 'district' => (string) $row->district])
                ->all(),
            'holders' => DB::table('sites')
                ->selectRaw('holder_name, count(*) as sites')
                ->groupBy('holder_name')->orderBy('holder_name')
                ->get()
                ->map(fn (object $row): array => ['holder_name' => (string) $row->holder_name, 'sites' => (int) $row->sites])
                ->all(),
            'bands' => array_map(
                fn (array $band): array => ['key' => $band['key'], 'type' => $band['type'], 'label' => $band['label']],
                PowerBand::BANDS,
            ),
        ]);

        return response()->json(['data' => $data, 'meta' => $current->meta()]);
    }
}
