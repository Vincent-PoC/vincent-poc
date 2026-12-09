<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Import\InvalidSourceFile;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Exception as UnreadableWorkbook;

class ImportStoreController extends Controller
{
    /**
     * Upload an ST licence export (.xlsx) and import it: the cleaning rules run
     * and the site data is replaced, all within this request (about 10 seconds
     * for the full export). One import at a time; a second one gets 409.
     */
    public function __invoke(Request $request, LicenceImporter $importer): JsonResponse
    {
        $request->validate([
            /** The ST export, at most 20 MB. */
            'file' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:20480'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $filename = mb_substr(basename($file->getClientOriginalName()), 0, 255);

        $lock = Cache::lock('evcs-import', 600);
        if (! $lock->get()) {
            return response()->json(['message' => 'Another import is running. Try again when it has finished.'], 409);
        }

        try {
            $batch = $importer->import((string) $file->getRealPath(), $filename);
        } catch (InvalidSourceFile $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        } catch (UnreadableWorkbook) {
            throw ValidationException::withMessages(['file' => 'The file is not a readable Excel workbook']);
        } finally {
            $lock->release();
        }

        return response()->json(['data' => ImportBatch::present($batch)], 201);
    }
}
