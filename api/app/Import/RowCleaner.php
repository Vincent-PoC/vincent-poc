<?php

namespace App\Import;

use App\Cleaning\Rules\RowRule;
use App\Cleaning\SiteRecord;

/**
 * Runs the row rules on one record and turns it into a site_rows row and its
 * import_issues rows. Used when the sheet is read, and again when an admin
 * corrects a row of a pending import.
 */
final class RowCleaner
{
    /**
     * @param  list<RowRule>  $rules  applied in order
     * @return array{row: array<string, mixed>|null, issues: list<array<string, mixed>>} row is null when a rule excluded it
     */
    public static function clean(int $importId, SiteRecord $record, array $rules): array
    {
        $issues = [];
        $now = now();

        foreach ($rules as $rule) {
            foreach ($rule->apply($record) as $issue) {
                $issues[] = [
                    'import_id' => $importId,
                    'source_row' => $record->sourceRow,
                    'code' => $issue->code->value,
                    'message' => mb_substr($issue->message, 0, 255),
                    'context' => json_encode($issue->context),
                    'created_at' => $now,
                ];
            }

            if ($record->excluded) {
                return ['row' => null, 'issues' => $issues];
            }
        }

        return ['row' => self::siteRow($importId, $record), 'issues' => $issues];
    }

    /**
     * The source values of a stored row, as the sheet gave them (or as an admin
     * corrected them): what the row rules start from.
     *
     * @return array<string, string>
     */
    public static function rawOf(object $row): array
    {
        $number = fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return [
            'source_no' => (string) $row->source_no,
            'licence_no' => (string) $row->licence_no_raw,
            'holder_name' => (string) $row->holder_name_raw,
            'address' => (string) $row->address,
            'state' => (string) $row->state,
            'district' => (string) $row->district_raw,
            'charger_spec' => (string) $row->charger_spec,
            'units_total' => (string) $row->units_total,
            'units_dc' => (string) $row->units_dc,
            'units_ac' => (string) $row->units_ac,
            'capacity_kw' => $number($row->capacity_kw),
            'validity' => (string) $row->validity_raw,
            'bays_total' => (string) $row->bays_total,
            'bays_ac' => (string) $row->bays_ac,
            'bays_dc' => (string) $row->bays_dc,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function siteRow(int $importId, SiteRecord $record): array
    {
        $raw = $record->raw;

        return [
            'import_id' => $importId,
            'source_row' => $record->sourceRow,
            'source_no' => $raw['source_no'],
            'licence_no' => $record->licenceNo,
            'licence_no_raw' => $raw['licence_no'],
            'holder_name' => $record->holderName,
            'holder_name_raw' => $raw['holder_name'],
            'address' => $raw['address'],
            'state' => StateName::resolve($raw['state'], $record->district),
            'district' => $record->district,
            'district_raw' => $raw['district'],
            'charger_spec' => $raw['charger_spec'],
            'chargers' => json_encode($record->chargers),
            'spec_parsed' => $record->specParsed,
            'spec_kw' => $record->specKw,
            'units_total' => $record->int('units_total'),
            'units_ac' => $record->int('units_ac'),
            'units_dc' => $record->int('units_dc'),
            'capacity_kw' => $record->float('capacity_kw'),
            'validity_raw' => $raw['validity'],
            'valid_from' => $record->validFrom,
            'valid_to' => $record->validTo,
            'bays_total' => $record->int('bays_total'),
            'bays_ac' => $record->int('bays_ac'),
            'bays_dc' => $record->int('bays_dc'),
        ];
    }
}
