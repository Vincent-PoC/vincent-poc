<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Admin\ImportLock;
use App\Http\Controllers\Controller;
use App\Import\ImportBusy;
use App\Import\StWebsiteCheck;
use App\Models\StCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class StCheckStoreController extends Controller
{
    /**
     * CI posts the result of the daily check of ST's website (st-check.yml):
     * `status=ok` with the fetched register as a CSV `file`, which is compared
     * with the live import without changing anything (about 10 seconds), or
     * `status=failed` with a `message`, which is emailed to the admin.
     * Authenticated with the `OPS_INGEST_TOKEN` bearer token; 503 while no
     * token is configured, 409 while an import action is running.
     */
    public function __invoke(Request $request, StWebsiteCheck $checks): JsonResponse
    {
        $token = (string) config('services.ops.ingest_token');
        if ($token === '') {
            return response()->json(['message' => 'Ops reporting is not configured.'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $valid = $request->validate([
            /** `ok`: the register was fetched (send `file`); `failed`: it was not (send `message`). */
            'status' => ['required', 'string', 'in:ok,failed'],
            /** The register as CSV, with ST's column names. */
            'file' => ['required_if:status,ok', 'prohibited_if:status,failed', 'file', 'extensions:csv', 'max:20480'],
            'message' => ['required_if:status,failed', 'nullable', 'string', 'max:1000'],
            'run_url' => ['nullable', 'url', 'max:255'],
        ]);
        $runUrl = $valid['run_url'] ?? null;

        if ($valid['status'] === 'failed') {
            $check = $checks->fail((string) $valid['message'], $runUrl);

            return response()->json(['data' => StCheck::present($check)], 201);
        }

        /** @var UploadedFile $file */
        $file = $request->file('file');
        try {
            $check = $checks->record((string) file_get_contents((string) $file->getRealPath()), $runUrl);
        } catch (ImportBusy) {
            return ImportLock::busy();
        }

        return response()->json(['data' => StCheck::present($check)], 201);
    }
}
