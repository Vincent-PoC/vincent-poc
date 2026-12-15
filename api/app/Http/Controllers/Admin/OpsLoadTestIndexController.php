<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Ops\LoadTestRunner;
use App\Ops\LoadTestUnavailable;
use Illuminate\Http\JsonResponse;

class OpsLoadTestIndexController extends Controller
{
    /**
     * Whether a load test can be started from the Ops page (`configured`:
     * GITHUB_ACTIONS_TOKEN is set), the VU limits and defaults, and the latest
     * nightly runs on GitHub Actions (`runs`, newest first; `event` is
     * `workflow_dispatch` for runs started by hand or from here). `error` says
     * why the runs could not be read.
     */
    public function __invoke(): JsonResponse
    {
        $runs = [];
        $error = null;
        if (LoadTestRunner::configured()) {
            try {
                $runs = LoadTestRunner::runs(5);
            } catch (LoadTestUnavailable $e) {
                $error = $e->getMessage();
            }
        }

        return response()->json(['data' => [
            'configured' => LoadTestRunner::configured(),
            'min_vus' => LoadTestRunner::MIN_VUS,
            'max_vus' => LoadTestRunner::MAX_VUS,
            'defaults' => LoadTestRunner::DEFAULTS,
            'runs' => $runs,
            'error' => $error,
        ]]);
    }
}
