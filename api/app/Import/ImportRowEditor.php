<?php

namespace App\Import;

use App\Cleaning\IssueCode;
use App\Cleaning\SiteRecord;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;

/**
 * Corrects or leaves out one row of a pending import, before it is made live.
 * A correction changes the row's source values; the row rules run on it again,
 * then the rules that need the whole import, the health score and the
 * comparison. The row keeps a manual_fix issue with every value it had before;
 * a row left out keeps a row_excluded issue with the reason and what it held.
 * Both remember the row's fingerprint (its source values as exported), so the
 * next import can apply them again to an unchanged row (CarriedFixes). An
 * admin can also add a row that is not in the export (row_added, with a
 * reason); leaving such a row out removes it again.
 */
final class ImportRowEditor
{
    /** Source values an admin may correct, with their limits. */
    public const FIELDS = [
        'licence_no' => 'string',
        'holder_name' => 'string',
        'address' => 'string',
        'state' => 'string',
        'district' => 'string',
        'charger_spec' => 'string',
        'units_ac' => 'integer',
        'units_dc' => 'integer',
        'capacity_kw' => 'number',
        'validity' => 'string',
    ];

    public function __construct(private readonly LicenceImporter $importer) {}

    /**
     * @param  array<string, string|int|float|null>  $values  some of FIELDS
     * @return array<string, array{from: string, to: string}> the fields that changed
     *
     * @throws ImportStateConflict unless the import is pending
     * @throws RowNotFound
     */
    public function correct(ImportBatch $batch, int $sourceRow, array $values): array
    {
        $this->assertPending($batch);
        $row = $this->row($batch, $sourceRow);

        $changes = DB::transaction(function () use ($batch, $row, $values): array {
            $changes = self::applyCorrection($batch->id, $row, $values);
            if ($changes !== []) {
                $this->importer->refresh($batch);
            }

            return $changes;
        });

        return $changes;
    }

    /**
     * The fingerprint of a row as exported: every source value except the
     * running number (BIL.), which shifts between exports.
     *
     * @param  array<string, string>  $raw  as RowCleaner::rawOf gives it
     */
    public static function fingerprint(array $raw): string
    {
        unset($raw['source_no']);

        return sha1((string) json_encode($raw));
    }

    /**
     * Corrects a row and runs the row rules on it again; the caller refreshes
     * the whole-import rules. Used by correct() and when an earlier correction
     * is carried to a new import.
     *
     * @param  array<string, string|int|float|null>  $values
     * @param  array<string, mixed>  $context  more to keep on the manual_fix issue
     * @return array<string, array{from: string, to: string}>
     */
    public static function applyCorrection(int $importId, object $row, array $values, array $context = []): array
    {
        $sourceRow = (int) $row->source_row;
        $raw = RowCleaner::rawOf($row);
        $fingerprint = self::fingerprint($raw);

        $changes = [];
        foreach (array_intersect_key($values, self::FIELDS) as $field => $value) {
            $value = trim((string) $value);
            if ($value !== $raw[$field]) {
                $changes[$field] = ['from' => $raw[$field], 'to' => $value];
                $raw[$field] = $value;
            }
        }
        if ($changes === []) {
            return [];
        }
        // Kept as exported the first time: "Original data" uses those values (OriginalRows).
        OriginalRows::keep($importId, $sourceRow);
        if (isset($changes['units_ac']) || isset($changes['units_dc'])) {
            $raw['units_total'] = (string) ((int) $raw['units_ac'] + (int) $raw['units_dc']);
        }

        $cleaned = RowCleaner::clean($importId, new SiteRecord($sourceRow, $raw), LicenceImporter::rowRules(exactDuplicates: false));

        // The row's own issues are found again; the whole-import ones by refresh().
        DB::table('import_issues')->where('import_id', $importId)->where('source_row', $sourceRow)
            ->whereNotIn('code', [IssueCode::DuplicateLicence->value, IssueCode::ManualFix->value, IssueCode::RowAdded->value])
            ->whereRaw("not (code = ? and coalesce(context->>'field', '') = 'holder_name')", [IssueCode::NameAliasApplied->value])
            ->delete();
        DB::table('import_issues')->insert($cleaned['issues']);
        DB::table('site_rows')->where('import_id', $importId)->where('source_row', $sourceRow)->update($cleaned['row'] ?? []);

        self::recordFix($importId, $sourceRow, $changes, ['fingerprint' => $fingerprint] + $context);

        return $changes;
    }

    /**
     * @return array{licence_no: string, holder_name: string, state: string, units: int} what the row held
     *
     * @throws ImportStateConflict unless the import is pending
     * @throws RowNotFound
     */
    public function exclude(ImportBatch $batch, int $sourceRow, string $reason): array
    {
        $this->assertPending($batch);
        $row = $this->row($batch, $sourceRow);

        return DB::transaction(function () use ($batch, $row, $reason): array {
            $held = self::isAdded($batch->id, (int) $row->source_row)
                ? self::removeAddition($batch->id, $row)
                : self::applyExclusion($batch->id, $row, $reason);
            $this->importer->refresh($batch);

            return $held;
        });
    }

    /**
     * Adds a row that is not in the export, after the last source row. The row
     * rules run on it (except the exact-duplicate one), then the whole-import
     * rules; it keeps a row_added issue with the reason.
     *
     * @param  array<string, string|int|float|null>  $values  FIELDS
     * @return int the new row's number
     *
     * @throws ImportStateConflict unless the import is pending
     */
    public function add(ImportBatch $batch, array $values, string $reason): int
    {
        $this->assertPending($batch);

        return DB::transaction(function () use ($batch, $values, $reason): int {
            $raw = [];
            foreach (array_keys(self::FIELDS) as $field) {
                $raw[$field] = trim((string) ($values[$field] ?? ''));
            }
            $sourceRow = self::applyAddition($batch->id, $raw, $reason);
            $this->importer->refresh($batch);

            return $sourceRow;
        });
    }

    /**
     * Stores an added row; the caller refreshes the whole-import rules. Used by
     * add() and when an added row is carried to a new import.
     *
     * @param  array<string, string>  $values  FIELDS, as source text
     * @param  array<string, mixed>  $context  more to keep on the row_added issue
     * @return int the new row's number
     */
    public static function applyAddition(int $importId, array $values, string $reason, array $context = []): int
    {
        $sourceRow = 1 + (int) max(
            DB::table('site_rows')->where('import_id', $importId)->max('source_row'),
            DB::table('import_issues')->where('import_id', $importId)->max('source_row'),
        );
        $raw = ['source_no' => ''] + array_intersect_key($values, self::FIELDS) + [
            'units_total' => (string) ((int) ($values['units_ac'] ?? 0) + (int) ($values['units_dc'] ?? 0)),
            'bays_total' => '',
            'bays_ac' => '',
            'bays_dc' => '',
        ];

        $cleaned = RowCleaner::clean($importId, new SiteRecord($sourceRow, $raw), LicenceImporter::rowRules(exactDuplicates: false));
        DB::table('site_rows')->insert($cleaned['row'] ?? []);
        DB::table('import_issues')->insert([...$cleaned['issues'], [
            'import_id' => $importId,
            'source_row' => $sourceRow,
            'code' => IssueCode::RowAdded->value,
            'message' => mb_substr("Added by an admin: {$reason}", 0, 255),
            'context' => json_encode(['reason' => $reason] + $context),
            'created_at' => now(),
        ]]);

        return $sourceRow;
    }

    /** Whether an admin added the row (it is not in the export). */
    public static function isAdded(int $importId, int $sourceRow): bool
    {
        return DB::table('import_issues')->where('import_id', $importId)->where('source_row', $sourceRow)
            ->where('code', IssueCode::RowAdded->value)->exists();
    }

    /**
     * An added row that is left out is removed, with its issues: it was never
     * in the export, so there is nothing to remember for the next import.
     *
     * @return array{licence_no: string, holder_name: string, state: string, units: int}
     */
    private static function removeAddition(int $importId, object $row): array
    {
        DB::table('import_issues')->where('import_id', $importId)->where('source_row', $row->source_row)->delete();
        DB::table('site_rows')->where('import_id', $importId)->where('source_row', $row->source_row)->delete();

        return [
            'licence_no' => (string) $row->licence_no,
            'holder_name' => (string) $row->holder_name,
            'state' => (string) $row->state,
            'units' => (int) $row->units_ac + (int) $row->units_dc,
        ];
    }

    /**
     * Leaves a row out; the caller refreshes the whole-import rules.
     *
     * @param  array<string, mixed>  $context  more to keep on the row_excluded issue
     * @return array{licence_no: string, holder_name: string, state: string, units: int}
     */
    public static function applyExclusion(int $importId, object $row, string $reason, array $context = []): array
    {
        $sourceRow = (int) $row->source_row;
        $held = [
            'licence_no' => (string) $row->licence_no,
            'holder_name' => (string) $row->holder_name,
            'state' => (string) $row->state,
            'units' => (int) $row->units_ac + (int) $row->units_dc,
        ];

        // Kept as exported: "Original data" still counts it (OriginalRows).
        OriginalRows::keep($importId, $sourceRow);
        // A corrected row keeps the fingerprint of the row as exported, so the
        // next import can still find it (CarriedFixes) and its values be read again.
        $fixed = DB::table('import_issues')->where('import_id', $importId)->where('source_row', $sourceRow)
            ->where('code', IssueCode::ManualFix->value)->value('context');
        $fingerprint = (string) (json_decode((string) $fixed, true)['fingerprint'] ?? '') ?: self::fingerprint(RowCleaner::rawOf($row));
        DB::table('import_issues')->where('import_id', $importId)->where('source_row', $sourceRow)->delete();
        DB::table('site_rows')->where('import_id', $importId)->where('source_row', $sourceRow)->delete();
        DB::table('import_issues')->insert([
            'import_id' => $importId,
            'source_row' => $sourceRow,
            'code' => IssueCode::RowExcluded->value,
            'message' => mb_substr("Left out by an admin: {$reason}", 0, 255),
            'context' => json_encode(['reason' => $reason] + $held + ['fingerprint' => $fingerprint] + $context),
            'created_at' => now(),
        ]);

        return $held;
    }

    /**
     * One manual_fix issue per row; a second correction adds to it and keeps
     * the first "from" of each field and the fingerprint of the row as exported.
     *
     * @param  array<string, array{from: string, to: string}>  $changes
     * @param  array<string, mixed>  $context
     */
    private static function recordFix(int $importId, int $sourceRow, array $changes, array $context): void
    {
        $existing = DB::table('import_issues')->where('import_id', $importId)->where('source_row', $sourceRow)
            ->where('code', IssueCode::ManualFix->value)->first();
        $before = $existing === null ? [] : (array) json_decode((string) $existing->context, true);
        $fields = $before['fields'] ?? [];
        foreach ($changes as $field => $change) {
            $fields[$field] = ['from' => $fields[$field]['from'] ?? $change['from'], 'to' => $change['to']];
        }
        $message = mb_substr('Corrected by an admin: '.implode(', ', array_keys($fields)), 0, 255);

        $context = ['fields' => $fields] + $before + $context; // the first fingerprint stays

        if ($existing === null) {
            DB::table('import_issues')->insert([
                'import_id' => $importId,
                'source_row' => $sourceRow,
                'code' => IssueCode::ManualFix->value,
                'message' => $message,
                'context' => json_encode($context),
                'created_at' => now(),
            ]);
        } else {
            DB::table('import_issues')->where('id', $existing->id)->update(['message' => $message, 'context' => json_encode($context)]);
        }
    }

    private function assertPending(ImportBatch $batch): void
    {
        if ($batch->status !== ImportBatch::STATUS_PENDING) {
            throw new ImportStateConflict('Only rows of a pending import can be changed');
        }
    }

    private function row(ImportBatch $batch, int $sourceRow): object
    {
        $row = DB::table('site_rows')->where('import_id', $batch->id)->where('source_row', $sourceRow)->first();
        if ($row === null) {
            throw new RowNotFound("Row {$sourceRow} is not in import #{$batch->id}");
        }

        return $row;
    }
}
