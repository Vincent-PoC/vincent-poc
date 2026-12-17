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
 *
 * Rows an admin added are added again, as they are now (with any correction),
 * unless the new export brings their licence number while the live export did
 * not: the Energy Commission's row then stands instead.
 *
 * When an upload is merged into the live data, only the licences in the file
 * are carried this way: the others are kept as they are, fixes and all
 * (LicenceImporter::keepLive).
 */
final class CarriedFixes
{
    /**
     * What was carried; null when the live import has nothing to carry.
     *
     * @param  list<string>|null  $onlyLicences  when merging: the licence numbers in the file; fixes of other licences are left alone
     * @return array{from_import: int, applied: list<array<string, mixed>>, not_applied: list<array<string, mixed>>}|null
     */
    public static function apply(ImportBatch $batch, ?ImportBatch $live, ?array $onlyLicences = null): ?array
    {
        if ($live === null) {
            return null;
        }
        $only = $onlyLicences === null ? null : array_flip($onlyLicences);

        $fixes = DB::table('import_issues')->where('import_id', $live->id)
            ->whereIn('code', [IssueCode::ManualFix->value, IssueCode::RowExcluded->value, IssueCode::RowAdded->value])
            ->orderBy('source_row')
            ->get(['source_row', 'code', 'context']);
        if ($fixes->isEmpty()) {
            return null;
        }
        [$additions, $fixes] = $fixes->partition(fn (object $fix): bool => $fix->code === IssueCode::RowAdded->value);
        $addedRows = $additions->pluck('source_row')->map(fn (mixed $row): int => (int) $row)->all();

        // The new import's rows by fingerprint (the first of identical rows).
        $rows = [];
        foreach (DB::table('site_rows')->where('import_id', $batch->id)->orderBy('source_row')->cursor() as $row) {
            $rows[ImportRowEditor::fingerprint(RowCleaner::rawOf($row))] ??= $row;
        }

        $applied = [];
        $notApplied = [];
        foreach ($fixes as $fix) {
            if (in_array((int) $fix->source_row, $addedRows, true)) {
                continue; // a correction of an added row is part of the row added again below
            }
            $context = (array) json_decode((string) $fix->context, true);
            $excluded = $fix->code === IssueCode::RowExcluded->value;
            if ($only !== null) {
                $licence = $excluded ? (string) ($context['licence_no'] ?? '')
                    : (string) DB::table('site_rows')->where('import_id', $live->id)->where('source_row', $fix->source_row)->value('licence_no');
                if (! isset($only[$licence])) {
                    continue; // kept with the live data, fix included
                }
            }
            $about = [
                'kind' => $excluded ? 'excluded' : 'corrected',
                'licence_no' => $excluded ? ($context['licence_no'] ?? '') : ($context['fields']['licence_no']['from'] ?? self::liveLicence($live->id, (int) $fix->source_row)),
            ];
            $fingerprint = $context['fingerprint'] ?? ($excluded ? null : self::fingerprintBefore($live->id, (int) $fix->source_row, (array) ($context['fields'] ?? [])));
            $row = is_string($fingerprint) ? ($rows[$fingerprint] ?? null) : null;
            unset($rows[(string) $fingerprint]); // one fix per row

            if ($row === null) {
                $licence = $excluded ? (string) ($context['licence_no'] ?? '')
                    : (string) DB::table('site_rows')->where('import_id', $live->id)->where('source_row', $fix->source_row)->value('licence_no');
                $notApplied[] = $about + [
                    'reason' => $fingerprint === null ? 'made before fixes were remembered' : 'the row changed in the new export',
                ] + ($excluded ? ['why' => $context['reason'] ?? ''] : ['fields' => $context['fields'] ?? []])
                    + self::onlyRowOf($batch->id, $licence);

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

        [$applied, $notApplied] = self::addAgain($batch, $live, $additions->all(), $applied, $notApplied, $only);

        return ['from_import' => $live->id, 'applied' => $applied, 'not_applied' => $notApplied];
    }

    /**
     * Applies a fix that was not applied, because the admin chose to: the
     * correction or exclusion is made on the row of the same licence in the
     * new import, and the fix moves to the applied list (`by_admin`). Only a
     * correction or exclusion whose licence has one row in the new import
     * can be applied this way; a licence the new export has is not added again.
     *
     * @return array<string, mixed> the fix as now applied
     *
     * @throws ImportStateConflict unless the import is pending
     * @throws RowNotFound when no such fix is waiting, or its row is gone
     */
    public static function applyAnyway(ImportBatch $batch, int $sourceRow, ImportRowEditor $editor): array
    {
        $carried = $batch->carried_fixes ?? ['from_import' => null, 'applied' => [], 'not_applied' => []];
        $index = null;
        foreach ($carried['not_applied'] as $i => $fix) {
            if (($fix['source_row'] ?? null) === $sourceRow && in_array($fix['kind'], ['corrected', 'excluded'], true)) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            throw new RowNotFound('No fix that was not applied is waiting for this row');
        }
        $fix = $carried['not_applied'][$index];

        return DB::transaction(function () use ($batch, $sourceRow, $editor, $carried, $index, $fix): array {
            unset($fix['reason']);
            if ($fix['kind'] === 'excluded') {
                $editor->exclude($batch, $sourceRow, (string) ($fix['why'] ?? ''));
            } else {
                $to = array_map(fn (array $f): string => (string) $f['to'], (array) ($fix['fields'] ?? []));
                $fix['fields'] = $editor->correct($batch, $sourceRow, $to) ?: $fix['fields']; // already so: nothing to change
            }
            $fix['by_admin'] = true;

            array_splice($carried['not_applied'], $index, 1);
            $carried['applied'][] = $fix;
            $batch->update(['carried_fixes' => $carried]);

            return $fix;
        });
    }

    /**
     * The row of a licence in an import, when it has exactly one: the row a
     * fix that was not applied can still be applied to.
     *
     * @return array{source_row?: int}
     */
    private static function onlyRowOf(int $importId, string $licence): array
    {
        if ($licence === '') {
            return [];
        }
        $rows = DB::table('site_rows')->where('import_id', $importId)->where('licence_no', $licence)->limit(2)->pluck('source_row');

        return $rows->count() === 1 ? ['source_row' => (int) $rows->first()] : [];
    }

    /**
     * @param  list<object>  $additions  the live import's row_added issues
     * @param  list<array<string, mixed>>  $applied
     * @param  list<array<string, mixed>>  $notApplied
     * @param  array<string, int>|null  $only  when merging: the licence numbers in the file
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    private static function addAgain(ImportBatch $batch, ImportBatch $live, array $additions, array $applied, array $notApplied, ?array $only = null): array
    {
        if ($additions === []) {
            return [$applied, $notApplied];
        }
        $addedRows = array_map(fn (object $fix): int => (int) $fix->source_row, $additions);
        $wasExported = DB::table('site_rows')->where('import_id', $live->id)->whereNotIn('source_row', $addedRows)
            ->distinct()->pluck('licence_no')->flip();
        $isExported = DB::table('site_rows')->where('import_id', $batch->id)->distinct()->pluck('licence_no')->flip();

        foreach ($additions as $fix) {
            $row = DB::table('site_rows')->where('import_id', $live->id)->where('source_row', $fix->source_row)->first();
            if ($row === null || ($only !== null && ! isset($only[$row->licence_no]))) {
                continue; // when merging, a licence not in the file is kept with the live data
            }
            $why = (string) (((array) json_decode((string) $fix->context, true))['reason'] ?? '');
            $about = ['kind' => 'added', 'licence_no' => (string) $row->licence_no, 'why' => $why];

            if ($isExported->has($row->licence_no) && ! $wasExported->has($row->licence_no)) {
                $notApplied[] = $about + ['reason' => 'the new export has this licence'];

                continue;
            }

            $values = array_intersect_key(RowCleaner::rawOf($row), ImportRowEditor::FIELDS);
            $sourceRow = ImportRowEditor::applyAddition($batch->id, $values, $why, ['carried_from' => $live->id]);
            $applied[] = $about + ['source_row' => $sourceRow];
        }

        return [$applied, $notApplied];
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
