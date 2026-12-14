<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Ops\OpsDigest;
use App\Ops\OpsDigestMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OpsDigestSendController extends Controller
{
    /**
     * Emails the daily or weekly report to the admin now.
     *
     * 503 while mail is not set up (no MAIL_PASSWORD).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $period = $request->validate([
            'period' => ['required', 'string', Rule::in(array_keys(OpsDigest::PERIODS))],
        ])['period'];

        $digest = OpsDigest::build($period);
        if (! OpsDigestMailer::send($digest)) {
            return response()->json(['message' => 'Email is not set up on this server.'], 503);
        }

        /** @var User $user */
        $user = $request->user();
        Audit::record(AuditAction::OpsDigestSent, $user, target: "{$period} report", details: ['sent_by' => 'admin', 'status' => $digest['status']]);

        return response()->json(['data' => ['sent' => true, 'period' => $period, 'status' => $digest['status']]]);
    }
}
