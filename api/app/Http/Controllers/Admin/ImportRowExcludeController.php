<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\ImportRowEditor;
use App\Import\ImportStateConflict;
use App\Import\RowNotFound;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ImportRowExcludeController extends Controller
{
    /**
     * Leave a row out of a pending import, with a reason. The import's issue
     * counts, health score and comparison are recomputed (returned as
     * `import`). 409 unless pending, 404 for a row that is not in the import.
     */
    public function __invoke(Request $request, ImportBatch $import, int $row, ImportRowEditor $editor): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']])['reason'];

        return Cache::lock(ImportLock::KEY, 120)->get(function () use ($request, $import, $row, $reason, $editor): JsonResponse {
            try {
                $held = $editor->exclude($import, $row, trim($reason));
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            } catch (RowNotFound $e) {
                return response()->json(['message' => $e->getMessage()], 404);
            }

            Audit::record(AuditAction::ImportRowExcluded, $request->user(), target: Audit::import($import)." row {$row}", details: ['source_row' => $row, 'reason' => trim($reason)] + $held);
            $import->refresh();

            return response()->json(['data' => ['import' => ImportBatch::present($import) + ['comparison' => $import->comparison]]]);
        }) ?: ImportLock::busy();
    }
}
