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

class ImportRowUpdateController extends Controller
{
    /**
     * Correct a row of a pending import: its source values change, the
     * cleaning rules run again, and the import's issue counts, health score and
     * comparison are recomputed (returned as `import`). 409 unless pending,
     * 404 for a row that is not in the import.
     */
    public function __invoke(Request $request, ImportBatch $import, int $row, ImportRowEditor $editor): JsonResponse
    {
        $values = $request->validate([
            'licence_no' => ['sometimes', 'required', 'string', 'max:255'],
            'holder_name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'required', 'string', 'max:2000'],
            'state' => ['sometimes', 'required', 'string', 'max:255'],
            'district' => ['sometimes', 'required', 'string', 'max:255'],
            'charger_spec' => ['sometimes', 'required', 'string', 'max:2000'],
            'units_ac' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000'],
            'units_dc' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000'],
            'capacity_kw' => ['sometimes', 'required', 'numeric', 'min:0', 'max:1000000'],
            'validity' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        return Cache::lock(ImportLock::KEY, 120)->get(function () use ($request, $import, $row, $values, $editor): JsonResponse {
            try {
                $changes = $editor->correct($import, $row, $values);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            } catch (RowNotFound $e) {
                return response()->json(['message' => $e->getMessage()], 404);
            }

            if ($changes !== []) {
                Audit::record(AuditAction::ImportRowEdited, $request->user(), target: Audit::import($import)." row {$row}", details: ['source_row' => $row, 'changes' => $changes]);
            }
            $import->refresh();

            return response()->json(['data' => ['changes' => (object) $changes, 'import' => ImportBatch::present($import) + ['comparison' => $import->comparison]]]);
        }) ?: ImportLock::busy();
    }
}
