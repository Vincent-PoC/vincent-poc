<?php

namespace App\Http\Controllers\Admin;

use App\Cleaning\IssueCode;
use App\Http\Controllers\Controller;
use App\Import\ImportRowEditor;
use App\Import\RowCleaner;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ImportRowIndexController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * Rows of an import that have issues, with every issue of each row and the
     * source values an admin can correct (`values`). Without `code`: the rows
     * with an issue that is still flagged (exact duplicates aside: they are
     * already left out). With `code`: the rows with that issue
     * (`manual_fix` for corrected rows, `row_excluded` for rows left out,
     * `row_added` for rows an admin added). With `q`: any row of the import whose
     * licence number or holder contains it, issues or not, to correct or leave
     * out a row of the live data. With `show=all` (and no `code`): every row of
     * the import, issues or not (rows left out are listed under `row_excluded`).
     */
    public function __invoke(Request $request, ImportBatch $import): JsonResponse
    {
        $valid = $request->validate([
            'code' => ['nullable', 'string', Rule::in(array_map(fn (IssueCode $c): string => $c->value, IssueCode::cases()))],
            'page' => ['nullable', 'integer', 'min:1'],
            /** Licence number or holder name, or part of it. */
            'q' => ['nullable', 'string', 'max:100'],
            /** `flagged` (default): rows with an open issue; `all`: every row. Ignored with `code` or `q`. */
            'show' => ['nullable', 'string', Rule::in(['flagged', 'all'])],
        ]);
        $all = ($valid['show'] ?? 'flagged') === 'all' && ! isset($valid['code']);
        $codes = isset($valid['code'])
            ? [$valid['code']]
            : array_map(fn (IssueCode $c): string => $c->value, array_values(array_filter(
                IssueCode::cases(),
                // Exact duplicates are already left out: nothing to correct.
                fn (IssueCode $c): bool => ! $c->isFixed() && $c !== IssueCode::ExactDuplicate,
            )));

        $q = trim((string) ($valid['q'] ?? ''));
        $page = (match (true) {
            $q !== '' => DB::table('site_rows')->where('import_id', $import->id)->where(function ($w) use ($q): void {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $w->where('licence_no', 'ilike', $like)->orWhere('licence_no_raw', 'ilike', $like)->orWhere('holder_name', 'ilike', $like);
            }),
            $all => DB::table('site_rows')->where('import_id', $import->id),
            default => DB::table('import_issues')->where('import_id', $import->id)->whereIn('code', $codes),
        })
            ->select('source_row')
            ->distinct()
            ->orderBy('source_row')
            ->paginate(self::PER_PAGE);

        $sourceRows = collect($page->items())->pluck('source_row')->all();
        $sites = DB::table('site_rows')->where('import_id', $import->id)->whereIn('source_row', $sourceRows)->get()->keyBy('source_row');
        /** @var array<int, list<array{code: string, message: string, context: mixed}>> $issues */
        $issues = [];
        foreach (DB::table('import_issues')->where('import_id', $import->id)->whereIn('source_row', $sourceRows)->orderBy('id')->get(['source_row', 'code', 'message', 'context']) as $issue) {
            $issues[(int) $issue->source_row][] = [
                'code' => (string) $issue->code,
                'message' => (string) $issue->message,
                'context' => json_decode((string) $issue->context, true),
            ];
        }

        $rows = array_map(function (int $sourceRow) use ($sites, $issues): array {
            $site = $sites->get($sourceRow);

            return [
                'source_row' => $sourceRow,
                'site' => $site === null ? null : [
                    'licence_no' => $site->licence_no,
                    'holder_name' => $site->holder_name,
                    'state' => $site->state,
                    'district' => $site->district,
                    'units_ac' => (int) $site->units_ac,
                    'units_dc' => (int) $site->units_dc,
                    'capacity_kw' => (float) $site->capacity_kw,
                    'spec_kw' => $site->spec_kw === null ? null : (float) $site->spec_kw,
                    'valid_from' => $site->valid_from,
                    'valid_to' => $site->valid_to,
                ],
                'values' => $site === null ? null : array_intersect_key(RowCleaner::rawOf($site), ImportRowEditor::FIELDS),
                'issues' => $issues[$sourceRow] ?? [],
            ];
        }, array_map('intval', $sourceRows));

        return response()->json([
            'data' => $rows,
            'meta' => [
                'import_id' => $import->id,
                'editable' => $import->status === ImportBatch::STATUS_PENDING,
                'code' => $valid['code'] ?? null,
                'show' => $all ? 'all' : 'flagged',
                'q' => $q === '' ? null : $q,
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }
}
