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
 * Corrections apply to this import only: the next export is read as it is.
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
        $raw = RowCleaner::rawOf($row);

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
        if (isset($changes['units_ac']) || isset($changes['units_dc'])) {
            $raw['units_total'] = (string) ((int) $raw['units_ac'] + (int) $raw['units_dc']);
        }

        DB::transaction(function () use ($batch, $sourceRow, $raw, $changes): void {
            $cleaned = RowCleaner::clean($batch->id, new SiteRecord($sourceRow, $raw), LicenceImporter::rowRules(exactDuplicates: false));

            // The row's own issues are found again; the whole-import ones by refresh().
            DB::table('import_issues')->where('import_id', $batch->id)->where('source_row', $sourceRow)
                ->whereNotIn('code', [IssueCode::DuplicateLicence->value, IssueCode::ManualFix->value])
                ->whereRaw("not (code = ? and coalesce(context->>'field', '') = 'holder_name')", [IssueCode::NameAliasApplied->value])
                ->delete();
            DB::table('import_issues')->insert($cleaned['issues']);
            DB::table('site_rows')->where('import_id', $batch->id)->where('source_row', $sourceRow)->update($cleaned['row'] ?? []);

            $this->recordFix($batch, $sourceRow, $changes);
            $this->importer->refresh($batch);
        });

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
        $held = [
            'licence_no' => (string) $row->licence_no,
            'holder_name' => (string) $row->holder_name,
            'state' => (string) $row->state,
            'units' => (int) $row->units_ac + (int) $row->units_dc,
        ];

        DB::transaction(function () use ($batch, $sourceRow, $reason, $held): void {
            DB::table('import_issues')->where('import_id', $batch->id)->where('source_row', $sourceRow)->delete();
            DB::table('site_rows')->where('import_id', $batch->id)->where('source_row', $sourceRow)->delete();
            DB::table('import_issues')->insert([
                'import_id' => $batch->id,
                'source_row' => $sourceRow,
                'code' => IssueCode::RowExcluded->value,
                'message' => mb_substr("Left out by an admin: {$reason}", 0, 255),
                'context' => json_encode(['reason' => $reason] + $held),
                'created_at' => now(),
            ]);
            $this->importer->refresh($batch);
        });

        return $held;
    }

    /**
     * One manual_fix issue per row; a second correction adds to it and keeps
     * the first "from" of each field.
     *
     * @param  array<string, array{from: string, to: string}>  $changes
     */
    private function recordFix(ImportBatch $batch, int $sourceRow, array $changes): void
    {
        $existing = DB::table('import_issues')->where('import_id', $batch->id)->where('source_row', $sourceRow)
            ->where('code', IssueCode::ManualFix->value)->first();
        $fields = $existing === null ? [] : (json_decode((string) $existing->context, true)['fields'] ?? []);
        foreach ($changes as $field => $change) {
            $fields[$field] = ['from' => $fields[$field]['from'] ?? $change['from'], 'to' => $change['to']];
        }
        $message = mb_substr('Corrected by an admin: '.implode(', ', array_keys($fields)), 0, 255);

        if ($existing === null) {
            DB::table('import_issues')->insert([
                'import_id' => $batch->id,
                'source_row' => $sourceRow,
                'code' => IssueCode::ManualFix->value,
                'message' => $message,
                'context' => json_encode(['fields' => $fields]),
                'created_at' => now(),
            ]);
        } else {
            DB::table('import_issues')->where('id', $existing->id)->update(['message' => $message, 'context' => json_encode(['fields' => $fields])]);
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
