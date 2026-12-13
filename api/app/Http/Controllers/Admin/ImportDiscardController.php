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

class ImportDiscardController extends Controller
{
    /**
     * Drop a pending import and its rows. The live data does not change.
     * 409 unless pending.
     */
    public function __invoke(Request $request, ImportBatch $import, LicenceImporter $importer): JsonResponse
    {
        return Cache::lock(ImportLock::KEY, 600)->get(function () use ($request, $import, $importer): JsonResponse {
            try {
                $batch = $importer->discard($import);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            Audit::record(AuditAction::ImportDiscarded, $request->user(), target: Audit::import($batch), details: Audit::importDetails($batch));

            return response()->json(['data' => ImportBatch::present($batch)]);
        }) ?: ImportLock::busy();
    }
}
