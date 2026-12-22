<?php

namespace App\Import;

use App\Cleaning\IssueCode;
use App\Cleaning\Rules\HolderAliasRule;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * The rows an admin left out of an import (row_excluded), kept whole in
 * excluded_site_rows. "Cleaned data" (the sites view) does not count them;
 * "Original data" (sites_as_reported) does, as ST's own report counts every
 * row of the export (user's choice, 2026-12-22).
 *
 * Rows left out before this table existed kept only a summary on their issue.
 * restoreMissing() reads them again from the import's kept Excel file.
 */
final class ExcludedRows
{
    /** Copies a row of site_rows here before the caller deletes it. */
    public static function keep(int $importId, int $sourceRow): void
    {
        $columns = self::columns();
        DB::table('excluded_site_rows')->where('import_id', $importId)->where('source_row', $sourceRow)->delete();
        DB::statement(
            "insert into excluded_site_rows ({$columns}) select {$columns} from site_rows where import_id = ? and source_row = ?",
            [$importId, $sourceRow],
        );
    }

    /**
     * Reads the left-out rows that are missing here again from the import's
     * Excel file (or, for an edit of the live data, the file it was made
     * from), for the live and the pending import, or with $all every import
     * that still has rows. A row is restored only when its values match the
     * fingerprint on its issue.
     *
     * @return array{restored: int, skipped: int}
     */
    public static function restoreMissing(bool $all = false): array
    {
        $imports = ImportBatch::query()
            ->whereIn('id', DB::table('import_issues')->where('code', IssueCode::RowExcluded->value)->distinct()->pluck('import_id'))
            ->when(! $all, fn ($q) => $q->where(fn ($w) => $w
                ->where('id', LicenceImporter::live()->id ?? 0)
                ->orWhere('status', ImportBatch::STATUS_PENDING)))
            ->orderBy('id')
            ->get();

        $restored = 0;
        $skipped = 0;
        foreach ($imports as $import) {
            [$r, $s] = self::restoreFor($import);
            $restored += $r;
            $skipped += $s;
        }

        return ['restored' => $restored, 'skipped' => $skipped];
    }

    /** @return array{0: int, 1: int} restored, skipped */
    private static function restoreFor(ImportBatch $import): array
    {
        $issues = DB::table('import_issues')
            ->where('import_id', $import->id)
            ->where('code', IssueCode::RowExcluded->value)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('excluded_site_rows as e')
                ->whereColumn('e.import_id', 'import_issues.import_id')
                ->whereColumn('e.source_row', 'import_issues.source_row'))
            ->get(['source_row', 'context'])
            ->mapWithKeys(fn (object $i): array => [(int) $i->source_row => (string) (json_decode((string) $i->context, true)['fingerprint'] ?? '')]);
        if ($issues->isEmpty()) {
            return [0, 0];
        }

        $file = self::fileOf($import);
        if ($file === null) {
            Log::warning("Left-out rows of import {$import->id} not restored: its Excel file is no longer kept");

            return [0, $issues->count()];
        }

        $rows = self::readRows($file['filename'], $file['content'], $issues->keys()->all());
        $columns = array_diff(Schema::getColumnListing('site_rows'), ['id']);
        $restored = 0;
        foreach ($issues as $sourceRow => $fingerprint) {
            $row = $rows[$sourceRow] ?? null;
            if ($row === null || ImportRowEditor::fingerprint(RowCleaner::rawOf($row)) !== $fingerprint) {
                continue;
            }
            $values = array_intersect_key((array) $row, array_flip($columns));
            DB::table('excluded_site_rows')->insert(['import_id' => $import->id] + $values);
            $restored++;
        }

        return [$restored, $issues->count() - $restored];
    }

    /** @return array{filename: string, content: string}|null */
    private static function fileOf(ImportBatch $import): ?array
    {
        $id = $import->id;
        for ($hops = 0; $id !== null && $hops < 10; $hops++) {
            $file = DB::table('import_files')->where('import_id', $id)->first(['filename', 'content']);
            if ($file !== null) {
                return ['filename' => (string) $file->filename, 'content' => (string) base64_decode((string) $file->content)];
            }
            $id = DB::table('imports')->where('id', $id)->value('edit_of');
        }

        return null;
    }

    /**
     * Reads the file as an import would, in a transaction that is rolled back,
     * and returns the wanted rows as they were cleaned.
     *
     * @param  list<int>  $sourceRows
     * @return array<int, object>
     */
    private static function readRows(string $filename, string $content, array $sourceRows): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'excl');
        file_put_contents($path, $content);

        DB::beginTransaction();
        try {
            $batch = ImportBatch::create(['filename' => $filename, 'status' => ImportBatch::STATUS_RUNNING, 'started_at' => now()]);
            Excel::import(new LicenceSheet($batch->id, LicenceImporter::rowRules()), $path, null, LicenceImporter::formatFor($filename));
            (new HolderAliasRule)->apply($batch->id);

            return DB::table('site_rows')->where('import_id', $batch->id)->whereIn('source_row', $sourceRows)->get()
                ->keyBy(fn (object $r): int => (int) $r->source_row)->all();
        } catch (Throwable $e) {
            Log::warning("Left-out rows could not be read from {$filename}: {$e->getMessage()}");

            return [];
        } finally {
            DB::rollBack();
            @unlink($path);
        }
    }

    private static function columns(): string
    {
        return implode(', ', array_diff(Schema::getColumnListing('site_rows'), ['id']));
    }
}
