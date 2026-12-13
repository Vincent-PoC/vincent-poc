<?php

namespace App\Import;

use App\Cleaning\Rules\RowRule;
use App\Cleaning\SiteRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;

/**
 * Reads the first sheet in chunks, runs the row rules and stores each chunk with
 * bulk inserts, so memory stays flat whatever the file size.
 */
final class LicenceSheet implements ToCollection, WithChunkReading
{
    private const CHUNK_SIZE = 500;

    /** @var array<string, int>|null */
    private ?array $columns = null;

    private int $sheetRow = 0;

    private int $rowsRead = 0;

    /**
     * @param  list<RowRule>  $rules  applied in order
     */
    public function __construct(
        private readonly int $importId,
        private readonly array $rules,
    ) {}

    /**
     * @param  Collection<int, Collection<int, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        $sites = [];
        $issues = [];
        $now = now();

        foreach ($rows as $row) {
            $this->sheetRow++;
            $cells = array_values(array_map(
                fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '',
                $row->all(),
            ));

            if ($this->columns === null) {
                $this->columns = SourceColumns::index($cells);

                continue;
            }

            if (implode('', $cells) === '') {
                continue;
            }

            $this->rowsRead++;
            $record = new SiteRecord($this->sheetRow, SourceColumns::map($cells, $this->columns));

            foreach ($this->rules as $rule) {
                foreach ($rule->apply($record) as $issue) {
                    $issues[] = [
                        'import_id' => $this->importId,
                        'source_row' => $record->sourceRow,
                        'code' => $issue->code->value,
                        'message' => mb_substr($issue->message, 0, 255),
                        'context' => json_encode($issue->context),
                        'created_at' => $now,
                    ];
                }

                if ($record->excluded) {
                    break;
                }
            }

            if (! $record->excluded) {
                $sites[] = $this->siteRow($record);
            }
        }

        foreach (array_chunk($sites, 250) as $batch) {
            DB::table('site_rows')->insert($batch);
        }
        foreach (array_chunk($issues, 500) as $batch) {
            DB::table('import_issues')->insert($batch);
        }
    }

    public function chunkSize(): int
    {
        return self::CHUNK_SIZE;
    }

    public function rowsRead(): int
    {
        return $this->rowsRead;
    }

    public function sawHeader(): bool
    {
        return $this->columns !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function siteRow(SiteRecord $record): array
    {
        $raw = $record->raw;

        return [
            'import_id' => $this->importId,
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
