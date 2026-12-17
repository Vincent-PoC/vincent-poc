<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\CarriedFixes;
use App\Import\ImportRowEditor;
use App\Import\ImportStateConflict;
use App\Import\RowNotFound;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ImportCarriedApplyController extends Controller
{
    /**
     * Apply an earlier fix that was not applied because the Energy Commission
     * changed the row: the admin keeps their correction or exclusion anyway,
     * on the row of the same licence (`source_row`, as the not-applied fix
     * gives it). The import is recomputed and returned as `import`. 409 unless
     * pending, 404 when no such fix is waiting.
     */
    public function __invoke(Request $request, ImportBatch $import, ImportRowEditor $editor): JsonResponse
    {
        $row = (int) $request->validate(['source_row' => ['required', 'integer', 'min:1']])['source_row'];

        return Cache::lock(ImportLock::KEY, 120)->get(function () use ($request, $import, $row, $editor): JsonResponse {
            try {
                $fix = CarriedFixes::applyAnyway($import, $row, $editor);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            } catch (RowNotFound $e) {
                return response()->json(['message' => $e->getMessage()], 404);
            }

            $excluded = $fix['kind'] === 'excluded';
            Audit::record(
                $excluded ? AuditAction::ImportRowExcluded : AuditAction::ImportRowEdited,
                $request->user(),
                target: Audit::import($import)." row {$row}",
                details: ['source_row' => $row, 'carried_from' => $import->carried_fixes['from_import'] ?? null, 'applied_anyway' => true]
                    + ($excluded ? ['reason' => $fix['why'] ?? ''] : ['changes' => $fix['fields'] ?? []]),
            );
            $import->refresh();

            return response()->json(['data' => ['import' => ImportBatch::present($import) + ['comparison' => $import->comparison]]]);
        }) ?: ImportLock::busy();
    }
}
