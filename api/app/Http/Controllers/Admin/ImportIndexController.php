<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ImportIndexController extends Controller
{
    /**
     * Import history, newest first (the last 50 runs, failed ones included).
     * Each run says whether its file is kept (`has_file`, the last five
     * confirmed imports and a pending one). meta names the live import, the
     * pending one awaiting review, the import a plain roll-back restores, and
     * every import a roll-back can go back to (none while one is pending).
     */
    public function __invoke(): JsonResponse
    {
        $withFile = DB::table('import_files')->pluck('import_id')->all();
        $pending = ImportBatch::where('status', ImportBatch::STATUS_PENDING)->latest('id')->value('id');
        $targets = $pending === null ? array_map(fn (ImportBatch $b): int => $b->id, LicenceImporter::rollBackTargets()) : [];

        return response()->json([
            'data' => ImportBatch::latest('id')->limit(50)->get()
                ->map(fn (ImportBatch $b): array => [...ImportBatch::present($b), 'has_file' => in_array($b->id, $withFile, true)])
                ->all(),
            'meta' => [
                'live_id' => LicenceImporter::live()?->id,
                'pending_id' => $pending,
                'roll_back_to_id' => $targets[0] ?? null,
                'roll_back_ids' => $targets,
            ],
        ]);
    }
}
