<?php

namespace App\Stats;

/**
 * Which rows the public statistics count, chosen per request with `?view=`
 * (App\Http\Middleware\SetStatsView):
 *
 * - `cleaned` (the API default): the live import after cleaning, without the
 *   rows that repeat another apart from BIL. (`exact_duplicate`).
 * - `st` (shown as "Original"): as the Energy Commission's (ST) own report
 *   counts them, every row of the export, so its totals match that report
 *   (view `sites_as_reported`). Licences are rows here too: each row of the
 *   export is one licence entry (user's choice, 2026-12-18).
 *
 * Power bands still leave out spec_unparsed rows and the trend date_invalid
 * rows in both: those rows have no band or start date to count under.
 */
final class StatsView
{
    public const CLEANED = 'cleaned';

    public const ST = 'st';

    public const VIEWS = [self::ST, self::CLEANED];

    public string $view = self::CLEANED;

    /** The table to query, always aliased `sites` so `sites.column` works in either view. */
    public function table(): string
    {
        return $this->view === self::ST ? 'sites_as_reported as sites' : 'sites';
    }

    /** How licences are counted: every row in `st`, distinct numbers in `cleaned`. */
    public function licencesSql(): string
    {
        return $this->view === self::ST ? 'count(*)' : 'count(distinct licence_no)';
    }

    /** For raw SQL: `from {$view->from()}`. */
    public function from(): string
    {
        return $this->view === self::ST ? 'sites_as_reported sites' : 'sites';
    }
}
