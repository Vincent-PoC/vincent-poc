<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OpsReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OpsSummaryController extends Controller
{
    /** Nightly runs shown in the trend. */
    private const TREND_RUNS = 30;

    /**
     * CloudOps dashboard: the latest main and nightly reports, and the
     * nightly k6 trend (oldest first).
     */
    public function __invoke(): JsonResponse
    {
        $latest = fn (string $source) => OpsReport::where('source', $source)->latest('run_at')->first();

        $trend = DB::table('ops_reports')
            ->where('source', 'nightly')
            ->orderByDesc('run_at')
            ->limit(self::TREND_RUNS)
            ->selectRaw("run_at, commit, run_url,
                (summary->'k6'->'load'->>'p95_ms')::float as load_p95_ms,
                (summary->'k6'->'load'->>'error_rate')::float as load_error_rate,
                (summary->'k6'->'spike'->>'p95_ms')::float as spike_p95_ms,
                (summary->'k6'->'spike'->>'error_rate')::float as spike_error_rate")
            ->get()
            ->reverse()
            ->values()
            ->map(fn (object $row) => [
                'run_at' => Carbon::parse($row->run_at)->toIso8601String(),
                'commit' => $row->commit,
                'run_url' => $row->run_url,
                'load_p95_ms' => $row->load_p95_ms,
                'load_error_rate' => $row->load_error_rate,
                'spike_p95_ms' => $row->spike_p95_ms,
                'spike_error_rate' => $row->spike_error_rate,
            ]);

        $main = $latest('main');
        $nightly = $latest('nightly');

        return response()->json(['data' => [
            'main' => $main ? OpsReport::present($main) : null,
            'nightly' => $nightly ? OpsReport::present($nightly) : null,
            'trend' => $trend->all(),
        ]]);
    }
}
