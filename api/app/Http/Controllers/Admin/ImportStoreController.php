<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\InvalidSourceFile;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Exception as UnreadableWorkbook;

class ImportStoreController extends Controller
{
    /**
     * Upload an ST licence export (.xlsx or .csv) and stage it: the cleaning rules run
     * and the rows are stored and compared with the live import, within this
     * request (about 10 seconds for the full export). Nothing public changes
     * until the admin confirms it (POST /imports/{id}/confirm). The response
     * holds the comparison. With `mode=merge` the file is merged into the live
     * data: its licences are added or replace the live rows of the same licence
     * number, and live licences it does not have are kept (`merge` in the
     * response says how many). The default, `replace`, replaces the live data
     * with the file. A pending import that was not confirmed is
     * discarded. A file identical to the live import's is refused. One import
     * action at a time; a second one gets 409.
     */
    public function __invoke(Request $request, LicenceImporter $importer): JsonResponse
    {
        $request->validate([
            /** The ST export, .xlsx or .csv, at most 20 MB. */
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:20480', function (string $attribute, mixed $value, Closure $fail): void {
                // The content has to match the name: a workbook for .xlsx, text for .csv.
                $expected = strtolower($value->getClientOriginalExtension()) === 'csv' ? ['csv', 'txt'] : ['xlsx'];
                if (! in_array($value->guessExtension(), $expected, true)) {
                    $fail('The file must be an Excel workbook (.xlsx) or a CSV file (.csv).');
                }
            }],
            /** `replace` (default): the file replaces the live data; `merge`: live licences the file does not have are kept. */
            'mode' => ['nullable', 'string', 'in:replace,merge'],
        ]);
        $merge = $request->input('mode') === 'merge';

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $filename = mb_substr(basename($file->getClientOriginalName()), 0, 255);

        $path = (string) $file->getRealPath();
        $live = LicenceImporter::live();
        if ($live?->file_hash !== null && hash_equals($live->file_hash, (string) hash_file('sha256', $path))) {
            $message = "This file is identical to the live import (#{$live->id})";
            Audit::record(AuditAction::ImportRejected, $request->user(), details: ['filename' => $filename, 'reason' => $message]);

            throw ValidationException::withMessages(['file' => $message]);
        }

        $lock = Cache::lock(ImportLock::KEY, 600);
        if (! $lock->get()) {
            return ImportLock::busy();
        }

        try {
            $batch = $importer->stage($path, $filename, $merge);
        } catch (InvalidSourceFile|UnreadableWorkbook $e) {
            $message = $e instanceof InvalidSourceFile ? $e->getMessage() : 'The file is not a readable Excel workbook or CSV file';
            Audit::record(AuditAction::ImportRejected, $request->user(), details: ['filename' => $filename, 'reason' => $message]);

            throw ValidationException::withMessages(['file' => $message]);
        } finally {
            $lock->release();
        }

        Audit::record(AuditAction::ImportStaged, $request->user(), target: Audit::import($batch), details: Audit::importDetails($batch));

        return response()->json(['data' => ImportBatch::present($batch) + ['comparison' => $batch->comparison]], 201);
    }
}
