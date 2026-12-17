<?php

namespace App\Http\Middleware;

use App\Stats\StatsView;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Reads `view` (st or cleaned; cleaned when absent) for the public statistics. */
class SetStatsView
{
    public function __construct(private readonly StatsView $view) {}

    public function handle(Request $request, Closure $next): Response
    {
        $view = $request->input('view', StatsView::CLEANED);
        if (! in_array($view, StatsView::VIEWS, true)) {
            return response()->json([
                'message' => 'The view must be st or cleaned.',
                'errors' => ['view' => ['The view must be st or cleaned.']],
            ], 422);
        }
        $this->view->view = $view;

        return $next($request);
    }
}
