<?php

use App\Import\OriginalRows;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "Original data" is every row as ST exported it (user's choice, 2026-12-22):
 * a row an admin corrected counts with its values as exported, a row an admin
 * left out counts too, and a row an admin added is not counted. The rows an
 * admin changed are kept as exported in original_site_rows (formerly
 * excluded_site_rows, App\Import\OriginalRows); every other row of the live
 * import comes from sites. An exact duplicate is counted again with the values
 * of the row it repeats, as exported, even when that row was corrected or left
 * out. "Cleaned data" (sites) is unchanged.
 *
 * The corrected rows of the live and pending import are read again from their
 * kept Excel file. Same columns as site_rows: a column added to site_rows
 * later must be added here too.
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
        Schema::rename('excluded_site_rows', 'original_site_rows');

        $c = fn (string $alias): string => implode(', ', array_map(fn (string $col): string => "{$alias}.{$col}", self::COLUMNS));
        DB::statement('drop view sites_as_reported');
        DB::statement(<<<SQL
            create view sites_as_reported as
            with exported as (
                select s.id, s.source_row, {$c('s')} from sites s
                where not exists (select 1 from original_site_rows o where o.import_id = s.import_id and o.source_row = s.source_row)
                union all
                select o.id, o.source_row, {$c('o')} from original_site_rows o
                where o.import_id = (select id from imports where status = 'completed' order by id desc limit 1)
            )
            select e.id, e.source_row, {$c('e')}, false as reported_copy
            from exported e
            where not exists (select 1 from import_issues a where a.import_id = e.import_id and a.source_row = e.source_row and a.code = 'row_added')
            union all
            select -i.id, i.source_row, {$c('e')}, true as reported_copy
            from import_issues i
            join exported e on e.import_id = i.import_id and e.source_row = (i.context->>'duplicate_of_row')::int
            where i.code = 'exact_duplicate'
            SQL);

        try {
            // Its own savepoint: a failure here must not abort the migration.
            $result = DB::transaction(fn (): array => OriginalRows::restoreMissing());
            Log::info('Corrected and left-out rows read again as exported', $result);
        } catch (Throwable $e) {
            Log::warning("Rows were not read again as exported: {$e->getMessage()}");
        }
    }

    public function down(): void
    {
        $columns = implode(', ', array_map(fn (string $col): string => "s.{$col}", self::COLUMNS));
        DB::statement('drop view sites_as_reported');
        DB::table('original_site_rows')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('import_issues as i')
            ->whereColumn('i.import_id', 'original_site_rows.import_id')
            ->whereColumn('i.source_row', 'original_site_rows.source_row')
            ->where('i.code', 'row_excluded'))->delete();
        Schema::rename('original_site_rows', 'excluded_site_rows');
        DB::statement(<<<SQL
            create view sites_as_reported as
            select s.id, s.source_row, {$columns}, false as reported_copy
            from sites s
            union all
            select -i.id, i.source_row, {$columns}, true as reported_copy
            from import_issues i
            join sites s on s.import_id = i.import_id and s.source_row = (i.context->>'duplicate_of_row')::int
            where i.code = 'exact_duplicate'
            union all
            select s.id, s.source_row, {$columns}, false as reported_copy
            from excluded_site_rows s
            where s.import_id = (select id from imports where status = 'completed' order by id desc limit 1)
            SQL);
    }
};
