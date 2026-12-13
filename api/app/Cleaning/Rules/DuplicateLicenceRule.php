<?php

namespace App\Cleaning\Rules;

use App\Cleaning\IssueCode;
use Illuminate\Support\Facades\DB;

/**
 * duplicate_licence: flags every row whose normalised licence number appears on
 * more than one row of the import. All rows are kept: "sites" counts rows and
 * "licences" counts distinct numbers.
 *
 * Runs in SQL after all rows are stored, because it needs the whole import.
 */
final class DuplicateLicenceRule
{
    /**
     * @return int rows flagged
     */
    public function apply(int $importId): int
    {
        $duplicated = DB::table('site_rows')
            ->select('licence_no')
            ->where('import_id', $importId)
            ->groupBy('licence_no')
            ->havingRaw('count(*) > 1');

        $rows = DB::table('site_rows')
            ->selectRaw(
                "import_id, source_row, ?, 'Licence number appears on more than one row', jsonb_build_object('licence_no', licence_no), now()",
                [IssueCode::DuplicateLicence->value],
            )
            ->where('import_id', $importId)
            ->whereIn('licence_no', $duplicated);

        return DB::table('import_issues')->insertUsing(
            ['import_id', 'source_row', 'code', 'message', 'context', 'created_at'],
            $rows,
        );
    }
}
