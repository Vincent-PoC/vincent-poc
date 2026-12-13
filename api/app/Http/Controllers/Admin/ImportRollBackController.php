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

class ImportRollBackController extends Controller
{
    /**
     * Restore the import that was live before the current one. The current one
     * is marked rolled back. 409 when there is no kept earlier import or an
     * import is pending.
     */
    public function __invoke(Request $request, LicenceImporter $importer): JsonResponse
    {
        return Cache::lock(ImportLock::KEY, 600)->get(function () use ($request, $importer): JsonResponse {
            $from = LicenceImporter::live();
            try {
                $live = $importer->rollBack();
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            Audit::record(AuditAction::ImportRolledBack, $request->user(), target: Audit::import($live), details: [
                'from_import' => $from?->id,
                'to_import' => $live->id,
                'filename' => $live->filename,
            ]);

            return response()->json(['data' => ImportBatch::present($live)]);
        }) ?: ImportLock::busy();
    }
}
