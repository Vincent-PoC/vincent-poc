<?php

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Controller;
use App\Http\Requests\SiteFilterRequest;
use App\Stats\SiteSearch;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SiteExportController extends Controller
{
    private const HEADERS = [
        'source_row', 'licence_no', 'holder_name', 'address', 'state', 'district', 'charger_spec',
        'units', 'units_ac', 'units_dc', 'capacity_kw', 'valid_from', 'valid_to',
        'bays_total', 'bays_ac', 'bays_dc', 'flags',
    ];

    /**
     * Explorer CSV export: every site matching the same filters as the list
     * (no paging), streamed. Flags are separated by ";".
     */
    public function __invoke(SiteFilterRequest $request, SiteSearch $search): StreamedResponse
    {
        $query = $search->query($request->filters());

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel reads the file as UTF-8
            fputcsv($out, self::HEADERS, escape: '');

            foreach ($query->lazy(500) as $row) {
                $site = SiteSearch::present($row);
                $site['flags'] = implode(';', $site['flags']);
                fputcsv($out, array_map(
                    fn (string $column): string => self::cell($site[$column]),
                    self::HEADERS,
                ), escape: '');
            }

            fclose($out);
        }, 'evcs-sites-'.now()->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Text starting with = + - @ would run as a formula in a spreadsheet:
     * prefix it with an apostrophe (CSV injection).
     */
    private static function cell(mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
