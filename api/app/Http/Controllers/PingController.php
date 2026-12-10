<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class PingController extends Controller
{
    /**
     * Ping
     *
     * Liveness check used by the frontend, the k6 smoke test and release.yml. Does not touch
     * the database. `commit` is the git commit of the running deploy (null outside Railway).
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'message' => 'pong',
            'timestamp' => now()->toIso8601String(),
            'commit' => config('app.commit'),
        ]);
    }
}
