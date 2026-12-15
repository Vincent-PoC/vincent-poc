<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\ImportRowEditor;
use App\Import\ImportStateConflict;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ImportRowStoreController extends Controller
{
    /**
     * Add a row that is not in the export to a pending import, with a reason.
     * The cleaning rules run on it and it is marked `row_added`; the import's
     * issue counts, health score and comparison are recomputed (returned as
     * `import`). The next import adds it again, unless the new export brings
     * its licence number. 409 unless pending.
     */
    public function __invoke(Request $request, ImportBatch $import, ImportRowEditor $editor): JsonResponse
    {
        $valid = $request->validate([
            'licence_no' => ['required', 'string', 'max:255'],
            'holder_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
            'state' => ['required', 'string', 'max:255'],
            'district' => ['required', 'string', 'max:255'],
            'charger_spec' => ['required', 'string', 'max:2000'],
            'units_ac' => ['required', 'integer', 'min:0', 'max:10000'],
            'units_dc' => ['required', 'integer', 'min:0', 'max:10000'],
            'capacity_kw' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'validity' => ['required', 'string', 'max:255'],
            /** Why the row is added, for example where the licence was confirmed. */
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);
        $reason = trim($valid['reason']);
        $values = array_intersect_key($valid, ImportRowEditor::FIELDS);

        return Cache::lock(ImportLock::KEY, 120)->get(function () use ($request, $import, $values, $reason, $editor): JsonResponse {
            try {
                $row = $editor->add($import, $values, $reason);
            } catch (ImportStateConflict $e) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            Audit::record(AuditAction::ImportRowAdded, $request->user(), target: Audit::import($import)." row {$row}", details: ['source_row' => $row, 'reason' => $reason, 'values' => $values]);
            $import->refresh();

            return response()->json(['data' => ['source_row' => $row, 'import' => ImportBatch::present($import) + ['comparison' => $import->comparison]]], 201);
        }) ?: ImportLock::busy();
    }
}
