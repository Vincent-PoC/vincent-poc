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
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Imports one ST licence export in two steps. stage() reads it in chunks,
 * applies every cleaning rule, stores the rows next to the live import's and
 * compares the two; nothing public changes yet. confirm() makes it the live
 * import ("sites" is a view of the latest completed import), discard() drops
 * it, and rollBack() restores the import that was live before.
 *
 * The rows of the live import and of the one before it are kept; older rows
 * are deleted when an import is confirmed. Used by the admin upload, and by the
 * evcs:import command, which stages and confirms in one go.
 */
final class LicenceImporter
{
    /** How many confirmed imports keep their rows and file: the live one and four to go back to. */
    public const KEEP = 5;

    public function __construct(private readonly ImportComparison $comparison) {}

    /**
     * The reader for a file, from its name: CSV (delimiter detected, UTF-8,
     * a BOM is skipped) or, by default, Excel.
     */
    public static function formatFor(string $filename): string
    {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
    }

    /** Stages and confirms at once (the evcs:import command). */
    public function import(string $path, string $filename): ImportBatch
    {
        return $this->confirm($this->stage($path, $filename));
    }

    /**
     * Reads, cleans and stores the file as a pending import, with its comparison
     * against the live import. A pending import that was not confirmed is
     * discarded first: there is only ever one.
     *
     * By default the file replaces the live data. With $merge, it is merged
     * into it: the file's licences are added or replace the live rows of the
     * same licence number, and the live licences the file does not have are
     * kept as they are (keepLive).
     */
    public function stage(string $path, string $filename, bool $merge = false): ImportBatch
    {
        $content = (string) file_get_contents($path);

        ImportBatch::where('status', ImportBatch::STATUS_PENDING)->get()->each($this->discard(...));

        $batch = ImportBatch::create([
            'filename' => $filename,
            'status' => ImportBatch::STATUS_RUNNING,
            'file_hash' => hash_file('sha256', $path) ?: null,
            'started_at' => now(),
        ]);

        try {
            DB::transaction(function () use ($batch, $path, $filename, $content, $merge): void {
                $sheet = new LicenceSheet($batch->id, self::rowRules());
                // Explicit type: an uploaded temp file has no extension to go by.
                Excel::import($sheet, $path, null, self::formatFor($filename));

                if (! $sheet->sawHeader() || $sheet->rowsRead() === 0) {
                    throw new InvalidSourceFile('The file has no data rows');
                }

                $live = self::live();
                $inFile = $merge && $live !== null
                    ? DB::table('site_rows')->where('import_id', $batch->id)->distinct()->pluck('licence_no')->map(fn (mixed $l): string => (string) $l)->all()
                    : null;

                // The live import's corrections and left-out rows, where the row did not change.
                $batch->update(['carried_fixes' => CarriedFixes::apply($batch, $live, $inFile)]);

                $kept = 0;
                if ($inFile !== null) {
                    $merged = $this->keepLive($batch, $live, $inFile);
                    $batch->update(['merge' => $merged]);
                    $kept = $merged['kept_rows'];
                }

                (new DuplicateLicenceRule)->apply($batch->id);
                (new HolderAliasRule)->apply($batch->id);
                $this->finishStaging($batch, $sheet->rowsRead() + $kept);
                $batch->update(['comparison' => $this->comparison->compare($batch->refresh(), self::live())]);
                DB::table('import_files')->insert([
                    'import_id' => $batch->id,
                    'filename' => $filename,
                    'size' => strlen($content),
                    'content' => base64_encode($content),
                    'created_at' => now(),
                ]);
            });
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
     * Opens the live data for editing: the live import's rows and issues
     * (corrections, left-out and added rows with them) are copied to a new
     * pending import, where an admin changes what is needed and confirms it
     * like an upload. Its fixes keep their fingerprints, so the next upload
     * carries them as it would the live import's. A pending import that was
     * not confirmed is discarded first.
     *
     * @throws ImportStateConflict when there is no live import
     */
    public function stageEdit(): ImportBatch
    {
        $live = self::live();
        if ($live === null) {
            throw new ImportStateConflict('There is no live import to edit');
        }

        ImportBatch::where('status', ImportBatch::STATUS_PENDING)->get()->each($this->discard(...));

        return DB::transaction(function () use ($live): ImportBatch {
            $batch = ImportBatch::create([
                'filename' => $live->filename,
                'status' => ImportBatch::STATUS_RUNNING,
                'file_hash' => $live->file_hash,
                'rows_read' => $live->rows_read,
                'edit_of' => $live->id,
                'started_at' => now(),
            ]);
            foreach (['site_rows', 'import_issues', 'original_site_rows'] as $table) {
                $columns = implode(', ', array_diff(Schema::getColumnListing($table), ['id', 'import_id']));
                DB::statement("insert into {$table} (import_id, {$columns}) select ?, {$columns} from {$table} where import_id = ?", [$batch->id, $live->id]);
            }

            return $this->refresh($batch);
        });
    }

    /**
     * Merging: copies the live import's rows of the licences the file does not
     * have, with their issues and fixes (rows left out and added included), to
     * the new import, numbered after its own rows. The rules that need the
     * whole import run again afterwards, so their issues are not copied.
     *
     * @param  list<string>  $inFile  the licence numbers in the file
     * @return array{from_import: int, kept_licences: int, kept_rows: int} kept_rows: source rows kept, rows an admin added aside (they count apart)
     */
    private function keepLive(ImportBatch $batch, ImportBatch $live, array $inFile): array
    {
        $offset = (int) max(
            DB::table('site_rows')->where('import_id', $batch->id)->max('source_row'),
            DB::table('import_issues')->where('import_id', $batch->id)->max('source_row'),
        );
        $rows = DB::table('site_rows')->where('import_id', $live->id)->whereNotIn('licence_no', $inFile)->pluck('source_row')->map(fn (mixed $r): int => (int) $r)->all();
        $leftOut = DB::table('import_issues')->where('import_id', $live->id)->where('code', IssueCode::RowExcluded->value)
            ->get(['source_row', 'context'])
            ->filter(fn (object $i): bool => ! in_array((string) (((array) json_decode((string) $i->context, true))['licence_no'] ?? ''), $inFile, true))
            ->pluck('source_row')->map(fn (mixed $r): int => (int) $r)->all();
        $sourceRows = array_values(array_unique([...$rows, ...$leftOut]));
        if ($sourceRows === []) {
            return ['from_import' => $live->id, 'kept_licences' => 0, 'kept_rows' => 0];
        }

        $placeholders = implode(', ', array_fill(0, count($sourceRows), '?'));
        $columns = implode(', ', array_diff(Schema::getColumnListing('site_rows'), ['id', 'import_id', 'source_row']));
        DB::insert(
            "insert into site_rows (import_id, source_row, {$columns}) select ?, source_row + ?, {$columns} from site_rows where import_id = ? and source_row in ({$placeholders})",
            [$batch->id, $offset, $live->id, ...$sourceRows],
        );
        // Rows kept as exported (corrected or left out) come along, for "Original data" (OriginalRows).
        DB::insert(
            "insert into original_site_rows (import_id, source_row, {$columns}) select ?, source_row + ?, {$columns} from original_site_rows where import_id = ? and source_row in ({$placeholders})",
            [$batch->id, $offset, $live->id, ...$sourceRows],
        );
        // The holder names are merged again over the whole import.
        DB::table('site_rows')->where('import_id', $batch->id)->where('source_row', '>', $offset)->update(['holder_name' => DB::raw('holder_name_raw')]);

        $columns = implode(', ', array_diff(Schema::getColumnListing('import_issues'), ['id', 'import_id', 'source_row']));
        DB::insert(
            "insert into import_issues (import_id, source_row, {$columns}) select ?, source_row + ?, {$columns} from import_issues where import_id = ? and source_row in ({$placeholders})
                and code <> ? and not (code = ? and context->>'field' = 'holder_name')",
            [$batch->id, $offset, $live->id, ...$sourceRows, IssueCode::DuplicateLicence->value, IssueCode::NameAliasApplied->value],
        );

        $added = DB::table('import_issues')->where('import_id', $live->id)->where('code', IssueCode::RowAdded->value)
            ->whereIn('source_row', $sourceRows)->distinct()->count('source_row');

        return [
            'from_import' => $live->id,
            'kept_licences' => DB::table('site_rows')->where('import_id', $live->id)->whereIn('source_row', $rows)->distinct()->count('licence_no'),
            'kept_rows' => count($sourceRows) - $added,
        ];
    }

    /** Makes a pending import the live one and deletes the rows no longer kept. */
    public function confirm(ImportBatch $batch): ImportBatch
    {
        if ($batch->status !== ImportBatch::STATUS_PENDING) {
            throw new ImportStateConflict('Only a pending import can be confirmed');
        }

        DB::transaction(function () use ($batch): void {
            $batch->update(['status' => ImportBatch::STATUS_COMPLETED, 'confirmed_at' => now()]);

            // Keep the last KEEP confirmed imports, rows and files, for downloads
            // and roll-backs; older ones keep only their history line.
            $keep = ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->latest('id')->limit(self::KEEP)->pluck('id');
            DB::table('import_issues')->whereNotIn('import_id', $keep)->delete();
            DB::table('site_rows')->whereNotIn('import_id', $keep)->delete();
            DB::table('original_site_rows')->whereNotIn('import_id', $keep)->delete();
            DB::table('import_files')->whereNotIn('import_id', $keep)->delete();
        });
        CurrentImport::forget();

        return $batch->refresh();
    }

    /** Drops a pending import and its rows. */
    public function discard(ImportBatch $batch): ImportBatch
    {
        if ($batch->status !== ImportBatch::STATUS_PENDING) {
            throw new ImportStateConflict('Only a pending import can be discarded');
        }

        DB::transaction(function () use ($batch): void {
            DB::table('import_issues')->where('import_id', $batch->id)->delete();
            DB::table('site_rows')->where('import_id', $batch->id)->delete();
            DB::table('original_site_rows')->where('import_id', $batch->id)->delete();
            DB::table('import_files')->where('import_id', $batch->id)->delete();
            $batch->update(['status' => ImportBatch::STATUS_DISCARDED]);
        });

        return $batch->refresh();
    }

    /**
     * Restores an earlier kept import: the given one, or the one live before the
     * current one. Every import confirmed after it is marked rolled back, so it
     * is the latest completed import again. Not while an import is pending: its
     * comparison is against the live import.
     *
     * @return ImportBatch the import that is live again
     */
    public function rollBack(?int $to = null): ImportBatch
    {
        $targets = self::rollBackTargets();
        $target = $to === null ? ($targets[0] ?? null) : collect($targets)->firstWhere('id', $to);
        if ($target === null) {
            throw new ImportStateConflict($to === null ? 'There is no earlier import to go back to' : 'That import is not one of the kept earlier imports');
        }
        if (ImportBatch::where('status', ImportBatch::STATUS_PENDING)->exists()) {
            throw new ImportStateConflict('Confirm or discard the pending import first');
        }

        ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->where('id', '>', $target->id)
            ->update(['status' => ImportBatch::STATUS_ROLLED_BACK]);
        CurrentImport::forget();

        return $target->refresh();
    }

    /**
     * The imports a roll-back can restore, newest first: the completed ones
     * before the live one whose rows are kept.
     *
     * @return list<ImportBatch>
     */
    public static function rollBackTargets(): array
    {
        $live = self::live();
        if ($live === null) {
            return [];
        }

        return ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)
            ->where('id', '<', $live->id)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('site_rows')->whereColumn('site_rows.import_id', 'imports.id'))
            ->latest('id')
            ->get()
            ->all();
    }

    /** The live import, read from the database (not the request cache). */
    public static function live(): ?ImportBatch
    {
        return ImportBatch::where('status', ImportBatch::STATUS_COMPLETED)->latest('id')->first();
    }

    /**
     * Order matters: duplicates are dropped first, the validity format is fixed
     * before dates are read, and the spec is parsed before kW is compared.
     * DuplicateLicenceRule and HolderAliasRule need the whole import and run in
     * SQL afterwards.
     *
     * Without ExactDuplicateRule when one corrected row is cleaned again: it
     * compares a row with the rows read before it, which only works while the
     * whole sheet is read.
     *
     * @return list<RowRule>
     */
    public static function rowRules(bool $exactDuplicates = true): array
    {
        return [
            ...($exactDuplicates ? [new ExactDuplicateRule] : []),
            new LicencePrefixRule,
            new ValidityFormatRule,
            new DateValidityRule,
            new SpecParseRule,
            new KwMismatchRule,
            new DistrictAliasRule,
        ];
    }

    /**
     * Runs the rules that need the whole import again, recounts the issues and
     * the health score, and compares with the live import again: after an
     * admin corrected or left out a row of a pending import.
     */
    public function refresh(ImportBatch $batch): ImportBatch
    {
        DB::transaction(function () use ($batch): void {
            DB::table('import_issues')->where('import_id', $batch->id)->where(function ($q): void {
                $q->where('code', IssueCode::DuplicateLicence->value)
                    ->orWhere(fn ($q) => $q->where('code', IssueCode::NameAliasApplied->value)->whereRaw("context->>'field' = 'holder_name'"));
            })->delete();
            // No row rule changes the holder: its name before the merge is the source value.
            DB::table('site_rows')->where('import_id', $batch->id)->update(['holder_name' => DB::raw('holder_name_raw')]);

            (new DuplicateLicenceRule)->apply($batch->id);
            (new HolderAliasRule)->apply($batch->id);
            $this->finishStaging($batch, (int) $batch->rows_read);
            $batch->update(['comparison' => $this->comparison->compare($batch->refresh(), self::live())]);
        });

        return $batch->refresh();
    }

    private function finishStaging(ImportBatch $batch, int $rowsRead): void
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
        // Rows an admin added count as source rows too.
        $sourceRows = $rowsRead + $counts[IssueCode::RowAdded->value];
        $flaggedRows = DB::table('import_issues')
            ->where('import_id', $batch->id)
            ->whereIn('code', $flagged)
            ->distinct()
            ->count('source_row');

        $batch->update([
            'status' => ImportBatch::STATUS_PENDING,
            'rows_read' => $rowsRead,
            'rows_imported' => DB::table('site_rows')->where('import_id', $batch->id)->count(),
            'issue_counts' => $counts,
            'health_score' => round(($sourceRows - $flaggedRows) / $sourceRows * 100, 1),
            'finished_at' => now(),
        ]);
    }
}
