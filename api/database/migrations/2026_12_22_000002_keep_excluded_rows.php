<?php

use App\Import\ExcludedRows;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rows an admin leaves out of an import are kept whole in excluded_site_rows
 * (App\Import\ExcludedRows) instead of only a summary on their issue, and
 * "Original data" (sites_as_reported) counts them, as ST's own report counts
 * every row of the export (user's choice, 2026-12-22). "Cleaned data" (sites)
 * still leaves them out.
 *
 * Same columns as site_rows (and the same id sequence, so ids stay unique
 * across both): a column added to site_rows later must be added here too.
 * The rows left out before this existed are read again from the kept Excel
 * file of the live and pending import.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'import_id', 'source_no', 'licence_no', 'licence_no_raw', 'holder_name', 'holder_name_raw',
        'address', 'state', 'district', 'district_raw', 'charger_spec', 'chargers', 'spec_parsed',
        'spec_kw', 'units_total', 'units_ac', 'units_dc', 'capacity_kw', 'validity_raw', 'valid_from',
        'valid_to', 'bays_total', 'bays_ac', 'bays_dc',
    ];

    public function up(): void
    {
        DB::statement('create table excluded_site_rows (like site_rows including defaults including constraints including indexes)');
        DB::statement('alter table excluded_site_rows add foreign key (import_id) references imports (id) on delete cascade');

        $this->view(excluded: true);

        try {
            // Its own savepoint: a failure here must not abort the migration.
            $result = DB::transaction(fn (): array => ExcludedRows::restoreMissing());
            Log::info('Left-out rows restored from the kept Excel files', $result);
        } catch (Throwable $e) {
            // The table and view stand; those rows count again once an admin re-imports.
            Log::warning("Left-out rows were not restored: {$e->getMessage()}");
        }
    }

    public function down(): void
    {
        $this->view(excluded: false);
        DB::statement('drop table excluded_site_rows');
    }

    private function view(bool $excluded): void
    {
        $columns = implode(', ', array_map(fn (string $c): string => "s.{$c}", self::COLUMNS));
        $excludedRows = ! $excluded ? '' : <<<SQL
            union all
            select s.id, s.source_row, {$columns}, false as reported_copy
            from excluded_site_rows s
            where s.import_id = (select id from imports where status = 'completed' order by id desc limit 1)
            SQL;

        DB::statement('drop view sites_as_reported');
        DB::statement(<<<SQL
            create view sites_as_reported as
            select s.id, s.source_row, {$columns}, false as reported_copy
            from sites s
            union all
            select -i.id, i.source_row, {$columns}, true as reported_copy
            from import_issues i
            join sites s on s.import_id = i.import_id and s.source_row = (i.context->>'duplicate_of_row')::int
            where i.code = 'exact_duplicate'
            {$excludedRows}
            SQL);
    }
};
