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
            $cleaned = RowCleaner::clean($this->importId, $record, $this->rules);
            array_push($issues, ...$cleaned['issues']);
            if ($cleaned['row'] !== null) {
                $sites[] = $cleaned['row'];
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
}
