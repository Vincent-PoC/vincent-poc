<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\ImportBusy;
use App\Import\ImportStateConflict;
use App\Import\StWebsiteCheck;
use App\Models\ImportBatch;
use App\Models\StCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StCheckReviewController extends Controller
{
    /**
     * Review what a check found on ST's website: its CSV is staged like an
     * upload that replaces the live data, and the response holds the
     * comparison. Nothing public changes until the admin confirms it. A
     * pending import that was not confirmed is discarded. 409 when the check
     * has nothing to review or an import action is running.
     */
    public function __invoke(Request $request, StCheck $check, StWebsiteCheck $checks): JsonResponse
    {
        try {
            $batch = $checks->review($check);
        } catch (ImportStateConflict $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (ImportBusy) {
            return ImportLock::busy();
        }

        Audit::record(AuditAction::ImportStaged, $request->user(), target: Audit::import($batch), details: Audit::importDetails($batch) + ['source' => 'ST website check #'.$check->id]);

        return response()->json(['data' => ImportBatch::present($batch) + ['comparison' => $batch->comparison]], 201);
    }
}
