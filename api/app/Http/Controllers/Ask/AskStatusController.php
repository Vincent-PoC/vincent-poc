<?php

namespace App\Http\Controllers\Ask;

use App\Ai\DataAssistant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class AskStatusController extends Controller
{
    /**
     * Whether "Ask the data" is on, and how many model requests are left today
     * for all visitors together.
     */
    public function __invoke(): JsonResponse
    {
        $limit = DataAssistant::dailyLimit();

        return response()->json([
            'data' => [
                'enabled' => DataAssistant::configured(),
                'model' => DataAssistant::configured() ? (string) config('services.ai.model') : null,
                'daily_limit' => $limit,
                'used_today' => DataAssistant::usedToday(),
                'remaining_today' => max(0, $limit - DataAssistant::usedToday()),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
