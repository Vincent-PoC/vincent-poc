<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class PingController extends Controller
{
    /**
     * Ping
     *
     * Liveness check used by the frontend and the k6 smoke test. Does not touch the database.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'message' => 'pong',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
