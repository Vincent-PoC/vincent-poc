<?php

namespace App\Import;

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\DateValidityRule;
use App\Cleaning\Rules\DistrictAliasRule;
use App\Cleaning\Rules\DuplicateLicenceRule;
use App\Cleaning\Rules\ExactDuplicateRule;
use App\Cleaning\Rules\HolderAliasRule;
use App\Cleaning\Rules\KwMismatchRule;
use App\Cleaning\Rules\LicencePrefixRule;
use App\Cleaning\Rules\RowRule;
use App\Cleaning\Rules\SpecParseRule;
use App\Cleaning\Rules\ValidityFormatRule;
use App\Models\ImportBatch;
use App\Stats\CurrentImport;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Imports one ST licence export: reads it in chunks, applies every cleaning
 * rule, replaces the sites table and records the batch with per-rule counts.
 * Used by the evcs:import command and the admin upload.
 */
final class LicenceImporter
{
    public function import(string $path, string $filename): ImportBatch
    {
        $batch = ImportBatch::create([
            'filename' => $filename,
            'status' => ImportBatch::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        try {
            DB::transaction(function () use ($batch, $path): void {
                DB::table('sites')->delete();

                $sheet = new LicenceSheet($batch->id, $this->rowRules());
                // Explicit type: an uploaded temp file has no .xlsx extension to go by.
                Excel::import($sheet, $path, null, ExcelFormat::XLSX);

                if (! $sheet->sawHeader() || $sheet->rowsRead() === 0) {
                    throw new InvalidSourceFile('The file has no data rows');
                }

                (new DuplicateLicenceRule)->apply($batch->id);
                (new HolderAliasRule)->apply($batch->id);
                $this->complete($batch, $sheet->rowsRead());
            });
            CurrentImport::forget();
        } catch (Throwable $e) {
            $batch->update([
                'status' => ImportBatch::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
            ]);

            throw $e;
        }

        return $batch->refresh();
    }

    /**
     * Order matters: duplicates are dropped first, the validity format is fixed
     * before dates are read, and the spec is parsed before kW is compared.
     * DuplicateLicenceRule and HolderAliasRule need the whole import and run in
     * SQL afterwards.
     *
     * @return list<RowRule>
     */
    private function rowRules(): array
    {
        return [
            new ExactDuplicateRule,
            new LicencePrefixRule,
            new ValidityFormatRule,
            new DateValidityRule,
            new SpecParseRule,
            new KwMismatchRule,
            new DistrictAliasRule,
        ];
    }

    private function complete(ImportBatch $batch, int $rowsRead): void
    {
        // Rows affected per rule (a row with two alias fixes counts once).
        $affected = DB::table('import_issues')
            ->where('import_id', $batch->id)
            ->groupBy('code')
            ->selectRaw('code, count(distinct source_row) as rows')
            ->pluck('rows', 'code');

        $counts = [];
        foreach (IssueCode::cases() as $code) {
            $counts[$code->value] = (int) ($affected[$code->value] ?? 0);
        }

        $flagged = array_map(
            fn (IssueCode $code): string => $code->value,
            array_values(array_filter(IssueCode::cases(), fn (IssueCode $code): bool => ! $code->isFixed())),
        );

        // Data Health Score: share of source rows with no flagged (unfixed) issue.
        $flaggedRows = DB::table('import_issues')
            ->where('import_id', $batch->id)
            ->whereIn('code', $flagged)
            ->distinct()
            ->count('source_row');

        $batch->update([
            'status' => ImportBatch::STATUS_COMPLETED,
            'rows_read' => $rowsRead,
            'rows_imported' => DB::table('sites')->where('import_id', $batch->id)->count(),
            'issue_counts' => $counts,
            'health_score' => round(($rowsRead - $flaggedRows) / $rowsRead * 100, 1),
            'finished_at' => now(),
        ]);
    }
}
