<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;

class ImportIndexController extends Controller
{
    /**
     * Import history, newest first (the last 50 runs, failed ones included).
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => ImportBatch::latest('id')->limit(50)->get()->map(ImportBatch::present(...))->all(),
        ]);
    }
}
