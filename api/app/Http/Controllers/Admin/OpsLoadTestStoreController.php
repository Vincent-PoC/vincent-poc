<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Ops\LoadTestBusy;
use App\Ops\LoadTestRunner;
use App\Ops\LoadTestUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpsLoadTestStoreController extends Controller
{
    /**
     * Start the nightly workflow on GitHub Actions now, with the given VUs for
     * the k6 load and spike tests (it also runs the scans and health checks;
     * about 16 minutes, then the results are on the Ops page). 503 while
     * GITHUB_ACTIONS_TOKEN is not set or GitHub refuses, 409 while a nightly
     * run is queued or running.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $vus = ['required', 'integer', 'min:'.LoadTestRunner::MIN_VUS, 'max:'.LoadTestRunner::MAX_VUS];
        $valid = $request->validate(['load_vus' => $vus, 'spike_vus' => $vus]);

        if (! LoadTestRunner::configured()) {
            return response()->json(['message' => 'Load tests cannot be started here: GITHUB_ACTIONS_TOKEN is not set on this server.'], 503);
        }

        /** @var User $user */
        $user = $request->user();
        try {
            // Only the account number leaves for GitHub, not the admin's name or email.
            LoadTestRunner::start((int) $valid['load_vus'], (int) $valid['spike_vus'], "admin #{$user->id}");
        } catch (LoadTestBusy $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (LoadTestUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        Audit::record(AuditAction::OpsLoadTestStarted, $user, target: 'nightly load test', details: ['load_vus' => (int) $valid['load_vus'], 'spike_vus' => (int) $valid['spike_vus']]);

        return response()->json(['data' => ['started' => true] + $valid], 202);
    }
}
