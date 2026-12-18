<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The live import as the Energy Commission's (ST) own report counts it: every
 * row of the export, so the rows left out as exact duplicates are counted
 * again. A duplicate is not stored; its issue names the imported row it
 * repeats, and that row's values are used, under the duplicate's own row
 * number and a negative id (the issue's) so it stays unique. `reported_copy`
 * marks those rows. The public pages read this view with "Original" (formerly "Match ST's report")
 * (App\Stats\StatsView); "Cleaned" reads `sites`.
 *
 * Lists the columns of site_rows as they are now: a column added to
 * site_rows later must be added here too (like the `sites` view).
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
        $columns = implode(', ', array_map(fn (string $c): string => "s.{$c}", self::COLUMNS));

        DB::statement(<<<SQL
            create view sites_as_reported as
            select s.id, s.source_row, {$columns}, false as reported_copy
            from sites s
            union all
            select -i.id, i.source_row, {$columns}, true as reported_copy
            from import_issues i
            join sites s on s.import_id = i.import_id and s.source_row = (i.context->>'duplicate_of_row')::int
            where i.code = 'exact_duplicate'
            SQL);
    }

    public function down(): void
    {
        DB::statement('drop view sites_as_reported');
    }
};
