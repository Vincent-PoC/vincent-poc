<?php

namespace App\Http\Controllers\DataQuality;

use App\Cleaning\IssueCode;
use App\Http\Controllers\Controller;
use App\Stats\CurrentImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DataQualityIssuesController extends Controller
{
    /**
     * Issues found in the latest import, in source row order, with the site
     * they belong to (null for exact duplicates, which were not imported).
     */
    public function __invoke(Request $request, CurrentImport $current): JsonResponse
    {
        $validated = $request->validate([
            /** Only issues with this code. */
            'code' => ['sometimes', 'nullable', Rule::enum(IssueCode::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $code = $validated['code'] ?? null;
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $importId = $current->batch()->id ?? 0;

        $result = $current->remember("issues:{$code}:{$page}:{$perPage}", function () use ($importId, $code, $page, $perPage): array {
            $paginator = DB::table('import_issues as i')
                ->leftJoin('sites as s', fn ($join) => $join
                    ->on('s.import_id', '=', 'i.import_id')
                    ->on('s.source_row', '=', 'i.source_row'))
                ->where('i.import_id', $importId)
                ->when($code, fn ($q) => $q->where('i.code', $code))
                ->select('i.id', 'i.source_row', 'i.code', 'i.message', 'i.context', 's.id as site_id', 's.licence_no', 's.holder_name', 's.state')
                ->orderBy('i.source_row')->orderBy('i.code')->orderBy('i.id')
                ->paginate($perPage, ['*'], 'page', $page);

            return [
                'rows' => array_map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'source_row' => (int) $row->source_row,
                    'code' => (string) $row->code,
                    'message' => (string) $row->message,
                    'context' => json_decode((string) $row->context, true),
                    'site' => $row->site_id === null ? null : [
                        'id' => (int) $row->site_id,
                        'licence_no' => (string) $row->licence_no,
                        'holder_name' => (string) $row->holder_name,
                        'state' => (string) $row->state,
                    ],
                ], $paginator->items()),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ];
        });

        return response()->json([
            'data' => $result['rows'],
            'meta' => [
                ...$current->meta(),
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
                'last_page' => $result['last_page'],
            ],
        ]);
    }
}
