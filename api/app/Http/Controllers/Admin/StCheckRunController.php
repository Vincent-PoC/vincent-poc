<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Ops\LoadTestBusy;
use App\Ops\LoadTestUnavailable;
use App\Ops\StCheckRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StCheckRunController extends Controller
{
    /**
     * Check ST's website now: starts st-check.yml on GitHub Actions (about 3
     * minutes, then the result is on GET /api/admin/st-check). 503 while
     * GITHUB_ACTIONS_TOKEN is not set or GitHub refuses, 409 while a check runs.
     */
    public function __invoke(Request $request): JsonResponse
    {
        if (! StCheckRunner::configured()) {
            return response()->json(['message' => 'ST cannot be checked from here: GITHUB_ACTIONS_TOKEN is not set on this server.'], 503);
        }

        /** @var User $user */
        $user = $request->user();
        try {
            // Only the account number leaves for GitHub, not the admin's name or email.
            StCheckRunner::start("admin #{$user->id}");
        } catch (LoadTestBusy $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (LoadTestUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        Audit::record(AuditAction::StCheckStarted, $user, target: 'ST website check');

        return response()->json(['data' => ['started' => true]], 202);
    }
}
