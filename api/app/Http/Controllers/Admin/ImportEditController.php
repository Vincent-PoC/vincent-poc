<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\ImportStateConflict;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ImportEditController extends Controller
{
    /**
     * Edit the live data: the live import's rows, with its corrections,
     * left-out rows and added rows, are copied to a new pending import
     * (`edit_of` names the live import). Correct, leave out or add rows there,
     * then confirm it like an upload; the next upload carries these changes
     * like any others. A pending import that was not confirmed is discarded.
     * 409 when there is no live import, or while another import action runs.
     */
    public function __invoke(Request $request, LicenceImporter $importer): JsonResponse
    {
        $lock = Cache::lock(ImportLock::KEY, 120);
        if (! $lock->get()) {
            return ImportLock::busy();
        }

        try {
            $batch = $importer->stageEdit();
        } catch (ImportStateConflict $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } finally {
            $lock->release();
        }

        Audit::record(AuditAction::ImportEditStarted, $request->user(), target: Audit::import($batch), details: ['edit_of' => $batch->edit_of] + Audit::importDetails($batch));

        return response()->json(['data' => ImportBatch::present($batch) + ['comparison' => $batch->comparison]], 201);
    }
}
