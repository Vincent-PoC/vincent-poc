<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;

class ImportIndexController extends Controller
{
    /**
     * Import history, newest first (the last 50 runs, failed ones included).
     * meta names the live import, the pending one awaiting review, and the
     * import a roll-back would restore.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => ImportBatch::latest('id')->limit(50)->get()->map(ImportBatch::present(...))->all(),
            'meta' => [
                'live_id' => LicenceImporter::live()?->id,
                'pending_id' => ImportBatch::where('status', ImportBatch::STATUS_PENDING)->latest('id')->value('id'),
                'roll_back_to_id' => ImportBatch::where('status', ImportBatch::STATUS_PENDING)->exists()
                    ? null
                    : LicenceImporter::rollBackTarget()?->id,
            ],
        ]);
    }
}
