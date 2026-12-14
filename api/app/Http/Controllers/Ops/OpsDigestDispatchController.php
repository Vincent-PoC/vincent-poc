<?php

namespace App\Http\Controllers\Ops;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Ops\OpsDigest;
use App\Ops\OpsDigestMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OpsDigestDispatchController extends Controller
{
    /**
     * CI asks for the daily or weekly report to be emailed to the admin,
     * after the nightly run. Authenticated with the `OPS_INGEST_TOKEN` bearer
     * token. Answers `sent: false` while mail is not set up.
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

        $period = $request->validate([
            'period' => ['required', 'string', Rule::in(array_keys(OpsDigest::PERIODS))],
        ])['period'];

        $digest = OpsDigest::build($period);
        $sent = OpsDigestMailer::send($digest);
        if ($sent) {
            Audit::record(AuditAction::OpsDigestSent, actor: 'CI', target: "{$period} report", details: ['sent_by' => 'nightly', 'status' => $digest['status']]);
        }

        return response()->json(['data' => ['sent' => $sent, 'period' => $period, 'status' => $digest['status']]]);
    }
}
