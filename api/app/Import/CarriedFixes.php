<?php

namespace App\Import;

use App\Cleaning\IssueCode;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;

/**
 * Carries the admin's corrections and left-out rows from the live import to a
 * new one. Each remembers the fingerprint of its row as exported; a row of the
 * new export with the same fingerprint is unchanged, so the same correction or
 * exclusion is applied to it again. When no row matches, the Energy
 * Commission changed the row: its data stands and the fix is reported as not
 * applied, for the admin to look at.
 */
final class CarriedFixes
{
    /**
     * What was carried; null when the live import has nothing to carry.
     *
     * @return array{from_import: int, applied: list<array<string, mixed>>, not_applied: list<array<string, mixed>>}|null
     */
    public static function apply(ImportBatch $batch, ?ImportBatch $live): ?array
    {
        if ($live === null) {
            return null;
        }

        $fixes = DB::table('import_issues')->where('import_id', $live->id)
            ->whereIn('code', [IssueCode::ManualFix->value, IssueCode::RowExcluded->value])
            ->orderBy('source_row')
            ->get(['source_row', 'code', 'context']);
        if ($fixes->isEmpty()) {
            return null;
        }

        // The new import's rows by fingerprint (the first of identical rows).
        $rows = [];
        foreach (DB::table('site_rows')->where('import_id', $batch->id)->orderBy('source_row')->cursor() as $row) {
            $rows[ImportRowEditor::fingerprint(RowCleaner::rawOf($row))] ??= $row;
        }

        $applied = [];
        $notApplied = [];
        foreach ($fixes as $fix) {
            $context = (array) json_decode((string) $fix->context, true);
            $excluded = $fix->code === IssueCode::RowExcluded->value;
            $about = [
                'kind' => $excluded ? 'excluded' : 'corrected',
                'licence_no' => $excluded ? ($context['licence_no'] ?? '') : ($context['fields']['licence_no']['from'] ?? self::liveLicence($live->id, (int) $fix->source_row)),
            ];
            $fingerprint = $context['fingerprint'] ?? ($excluded ? null : self::fingerprintBefore($live->id, (int) $fix->source_row, (array) ($context['fields'] ?? [])));
            $row = is_string($fingerprint) ? ($rows[$fingerprint] ?? null) : null;
            unset($rows[(string) $fingerprint]); // one fix per row

            if ($row === null) {
                $notApplied[] = $about + [
                    'reason' => $fingerprint === null ? 'made before fixes were remembered' : 'the row changed in the new export',
                ] + ($excluded ? ['why' => $context['reason'] ?? ''] : ['fields' => $context['fields'] ?? []]);

                continue;
            }

            $carried = ['carried_from' => $live->id];
            if ($excluded) {
                ImportRowEditor::applyExclusion($batch->id, $row, (string) ($context['reason'] ?? ''), $carried);
                $applied[] = $about + ['source_row' => (int) $row->source_row, 'why' => $context['reason'] ?? ''];
            } else {
                $to = array_map(fn (array $f): string => (string) $f['to'], (array) ($context['fields'] ?? []));
                $changes = ImportRowEditor::applyCorrection($batch->id, $row, $to, $carried);
                $applied[] = $about + ['source_row' => (int) $row->source_row, 'fields' => $changes];
            }
        }

        return ['from_import' => $live->id, 'applied' => $applied, 'not_applied' => $notApplied];
    }

    /**
     * A correction made before fingerprints were kept: the live row with the
     * values it had before the correction is the row as exported.
     *
     * @param  array<string, array{from: string, to: string}>  $fields
     */
    private static function fingerprintBefore(int $importId, int $sourceRow, array $fields): ?string
    {
        $row = DB::table('site_rows')->where('import_id', $importId)->where('source_row', $sourceRow)->first();
        if ($row === null || $fields === []) {
            return null;
        }
        $raw = RowCleaner::rawOf($row);
        foreach ($fields as $field => $change) {
            $raw[$field] = (string) $change['from'];
        }
        if (isset($fields['units_ac']) || isset($fields['units_dc'])) {
            $raw['units_total'] = (string) ((int) $raw['units_ac'] + (int) $raw['units_dc']);
        }

        return ImportRowEditor::fingerprint($raw);
    }

    private static function liveLicence(int $importId, int $sourceRow): string
    {
        return (string) DB::table('site_rows')->where('import_id', $importId)->where('source_row', $sourceRow)->value('licence_no_raw');
    }
}
