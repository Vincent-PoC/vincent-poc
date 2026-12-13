<?php

namespace App\Cleaning\Rules;

use App\Cleaning\IssueCode;
use Illuminate\Support\Facades\DB;

/**
 * name_alias_applied (licence holders): spellings of the same company that
 * differ only in punctuation, spacing or case ("EV CONNECTION SDN. BHD." and
 * "EV CONNECTION SDN BHD") are merged into the spelling used most often in the
 * import (ties: the alphabetically first). Companies with a single spelling are
 * left alone. Operator shares use the merged names.
 *
 * Runs in SQL after all rows are stored, because the choice needs the whole import.
 */
final class HolderAliasRule
{
    private const KEY = "regexp_replace(upper(holder_name), '[^A-Z0-9]', '', 'g')";

    /**
     * @return int rows renamed
     */
    public function apply(int $importId): int
    {
        // The key is computed once per row ("keyed", materialised) and joined on
        // with a plain equality. Joining on the regexp expression let Postgres
        // re-evaluate it for every row pair: 90 s instead of milliseconds on a
        // table just replaced in the same transaction, whose statistics are stale.
        $key = self::KEY;
        $canonical = <<<SQL
            with keyed as materialized (
                select id, source_row, holder_name, {$key} as key
                from site_rows where import_id = :import_id
            ),
            spellings as (
                select key, holder_name, count(*) as n from keyed group by 1, 2
            ),
            merged as (
                select distinct on (key) key, holder_name as canonical
                from spellings
                where key in (select key from spellings group by key having count(*) > 1)
                order by key, n desc, holder_name
            ),
            renamed as (
                select k.id, k.source_row, k.holder_name, m.canonical
                from keyed k join merged m on m.key = k.key
                where k.holder_name <> m.canonical
            )
            SQL;

        DB::insert(<<<SQL
            {$canonical}
            insert into import_issues (import_id, source_row, code, message, context, created_at)
            select :import_id2, r.source_row, :code,
                   left('holder_name "' || r.holder_name || '" merged into "' || r.canonical || '"', 255),
                   jsonb_build_object('field', 'holder_name', 'from', r.holder_name, 'to', r.canonical),
                   now()
            from renamed r
            SQL, [
            'import_id' => $importId,
            'code' => IssueCode::NameAliasApplied->value,
            'import_id2' => $importId,
        ]);

        return DB::update(<<<SQL
            {$canonical}
            update site_rows s set holder_name = r.canonical
            from renamed r
            where s.id = r.id
            SQL, ['import_id' => $importId]);
    }
}
