<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\ImportStateConflict;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class ImportConfirmController extends Controller
{
    /**
     * Make a pending import live: the public endpoints serve it from now on
     * (browsers may show the old numbers for up to 5 minutes, the public cache
     * time). The import it replaces is kept for a roll-back. 409 unless pending.
     */
    public function __invoke(ImportBatch $import, LicenceImporter $importer): JsonResponse
    {
        return Cache::lock(ImportLock::KEY, 600)->get(function () use ($import, $importer): JsonResponse {
            try {
                $batch = $importer->confirm($import);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return response()->json(['data' => ImportBatch::present($batch)]);
        }) ?: ImportLock::busy();
    }
}
