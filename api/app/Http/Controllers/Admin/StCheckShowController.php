<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\StWebsiteCheck;
use App\Models\StCheck;
use App\Ops\StCheckRunner;
use Illuminate\Http\JsonResponse;

class StCheckShowController extends Controller
{
    /**
     * The daily check of ST's website: the latest check, and the latest one
     * that found changes and can still be reviewed (a later failed check does
     * not hide it), unless its data is already live. `can_run` says whether "Check ST now" can start one here.
     */
    public function __invoke(): JsonResponse
    {
        $latest = StCheck::latest('id')->first();
        $reviewable = StWebsiteCheck::reviewable();
        if ($reviewable !== null && ! StCheck::present($reviewable)['can_review']) {
            $reviewable = null;
        }

        return response()->json(['data' => [
            'can_run' => StCheckRunner::configured(),
            'latest' => $latest === null ? null : StCheck::present($latest),
            'reviewable' => $reviewable === null ? null : StCheck::present($reviewable),
        ]]);
    }
}
