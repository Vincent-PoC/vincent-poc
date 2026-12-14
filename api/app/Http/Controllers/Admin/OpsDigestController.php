<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Ops\OpsDigest;
use App\Ops\OpsDigestMailer;
use App\Ops\OpsDigestMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OpsDigestController extends Controller
{
    /**
     * Daily or weekly operations report: CI runs, tests, k6, scans, health,
     * imports and admin logins over the last 24 hours or 7 days, with the same
     * report as Markdown, and whether it can be emailed.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $period = $request->validate([
            'period' => ['sometimes', 'string', Rule::in(array_keys(OpsDigest::PERIODS))],
        ])['period'] ?? 'daily';

        $digest = OpsDigest::build($period);

        return response()->json([
            'data' => $digest + [
                'markdown' => OpsDigestMarkdown::render($digest, OpsDigestMailer::environment()),
                'mail_configured' => OpsDigestMailer::configured(),
            ],
        ]);
    }
}
