<?php

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Controller;
use App\Http\Requests\SiteFilterRequest;
use App\Stats\CurrentImport;
use App\Stats\SiteSearch;
use Illuminate\Http\JsonResponse;

class SiteIndexController extends Controller
{
    /**
     * Explorer: sites of the latest import, filtered, searched, sorted and
     * paginated. Each row lists its cleaning flags (issue codes).
     */
    public function __invoke(SiteFilterRequest $request, SiteSearch $search, CurrentImport $current): JsonResponse
    {
        $filters = $request->filters();
        $page = (int) $request->validated('page', 1);
        $perPage = (int) $request->validated('per_page', 25);

        $result = $current->remember(
            'sites:'.md5((string) json_encode([$filters, $page, $perPage])),
            function () use ($search, $filters, $page, $perPage): array {
                $paginator = $search->query($filters)->paginate($perPage, ['*'], 'page', $page);

                return [
                    'rows' => array_map(SiteSearch::present(...), $paginator->items()),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ];
            },
        );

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
