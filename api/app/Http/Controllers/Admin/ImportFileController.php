<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Import\LicenceImporter;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Symfony\Component\HttpFoundation\Response;

class ImportFileController extends Controller
{
    /**
     * The file (Excel or CSV) uploaded for an import, as it was uploaded. Kept for the
     * last five confirmed imports and a pending one; 404 otherwise.
     */
    public function __invoke(Request $request, ImportBatch $import): Response|JsonResponse
    {
        $file = DB::table('import_files')->where('import_id', $import->id)->first(['filename', 'content']);
        if ($file === null) {
            return response()->json(['message' => 'The file of this import is no longer kept.'], 404);
        }

        Audit::record(AuditAction::ImportFileDownloaded, $request->user(), target: Audit::import($import), details: ['filename' => $file->filename]);

        $name = preg_replace('/[^\w.\- ]+/u', '_', (string) $file->filename) ?: 'import.xlsx';

        return response((string) base64_decode((string) $file->content), 200, [
            'Content-Type' => LicenceImporter::formatFor($name) === ExcelFormat::CSV
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
