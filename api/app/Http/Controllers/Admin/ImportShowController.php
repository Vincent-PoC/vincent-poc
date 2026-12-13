<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;

class ImportShowController extends Controller
{
    /**
     * One import with its comparison against the import that was live when it
     * was staged (null for imports staged before comparisons existed).
     */
    public function __invoke(ImportBatch $import): JsonResponse
    {
        return response()->json(['data' => ImportBatch::present($import) + ['comparison' => $import->comparison]]);
    }
}
