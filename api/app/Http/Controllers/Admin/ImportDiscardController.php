<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\ImportStateConflict;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class ImportDiscardController extends Controller
{
    /**
     * Drop a pending import and its rows. The live data does not change.
     * 409 unless pending.
     */
    public function __invoke(ImportBatch $import, LicenceImporter $importer): JsonResponse
    {
        return Cache::lock(ImportLock::KEY, 600)->get(function () use ($import, $importer): JsonResponse {
            try {
                $batch = $importer->discard($import);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return response()->json(['data' => ImportBatch::present($batch)]);
        }) ?: ImportLock::busy();
    }
}
