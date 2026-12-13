<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\ImportStateConflict;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class ImportRollBackController extends Controller
{
    /**
     * Restore the import that was live before the current one. The current one
     * is marked rolled back. 409 when there is no kept earlier import or an
     * import is pending.
     */
    public function __invoke(LicenceImporter $importer): JsonResponse
    {
        return Cache::lock(ImportLock::KEY, 600)->get(function () use ($importer): JsonResponse {
            try {
                $live = $importer->rollBack();
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return response()->json(['data' => ImportBatch::present($live)]);
        }) ?: ImportLock::busy();
    }
}
