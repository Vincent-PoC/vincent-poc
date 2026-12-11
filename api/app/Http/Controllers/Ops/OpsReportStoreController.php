<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Http\Requests\OpsReportRequest;
use App\Models\OpsReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class OpsReportStoreController extends Controller
{
    /**
     * CI posts a run summary for the CloudOps dashboard.
     *
     * Authenticated with the `OPS_INGEST_TOKEN` bearer token, not an admin
     * session. Returns 503 while no token is configured. Posting the same run
     * again replaces its summary.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.ops.ingest_token');
        if ($token === '') {
            return response()->json(['message' => 'Ops reporting is not configured.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        /** @var OpsReportRequest $valid */
        $valid = app(OpsReportRequest::class);
        $data = $valid->validated();

        $report = OpsReport::updateOrCreate(
            ['source' => $data['source'], 'run_id' => $data['run']['id']],
            [
                'run_url' => $data['run']['url'],
                'commit' => $data['run']['commit'],
                'run_at' => $data['run']['at'],
                'summary' => Arr::except($data, ['source']),
            ],
        );

        OpsReport::where('run_at', '<', now()->subDays(OpsReport::KEEP_DAYS))->delete();

        return response()->json(['data' => OpsReport::present($report)], $report->wasRecentlyCreated ? 201 : 200);
    }
}
