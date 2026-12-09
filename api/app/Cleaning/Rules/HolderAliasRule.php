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
        $canonical = <<<SQL
            with spellings as (
                select {$this->key()} as key, holder_name, count(*) as n
                from sites where import_id = :import_id
                group by 1, 2
            ),
            merged as (
                select distinct on (key) key, holder_name as canonical
                from spellings
                where key in (select key from spellings group by key having count(*) > 1)
                order by key, n desc, holder_name
            )
            SQL;

        DB::insert(<<<SQL
            {$canonical}
            insert into import_issues (import_id, source_row, code, message, context, created_at)
            select s.import_id, s.source_row, :code,
                   left('holder_name "' || s.holder_name || '" merged into "' || m.canonical || '"', 255),
                   jsonb_build_object('field', 'holder_name', 'from', s.holder_name, 'to', m.canonical),
                   now()
            from sites s join merged m on m.key = {$this->key('s')}
            where s.import_id = :import_id2 and s.holder_name <> m.canonical
            SQL, [
            'import_id' => $importId,
            'code' => IssueCode::NameAliasApplied->value,
            'import_id2' => $importId,
        ]);

        return DB::update(<<<SQL
            {$canonical}
            update sites s set holder_name = m.canonical
            from merged m
            where m.key = {$this->key('s')} and s.import_id = :import_id2 and s.holder_name <> m.canonical
            SQL, ['import_id' => $importId, 'import_id2' => $importId]);
    }

    private function key(?string $alias = null): string
    {
        return $alias === null ? self::KEY : str_replace('holder_name', "{$alias}.holder_name", self::KEY);
    }
}
