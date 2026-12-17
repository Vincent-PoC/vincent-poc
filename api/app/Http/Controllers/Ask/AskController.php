<?php

namespace App\Http\Controllers\Ask;

use App\Ai\AiUnavailable;
use App\Ai\DataAssistant;
use App\Http\Controllers\Controller;
use App\Stats\DashboardStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AskController extends Controller
{
    /**
     * Ask the data in plain language. A chat model answers from the dashboard's
     * own statistics (headline KPIs and the chart builder) and returns the
     * figures it used. The answer is AI generated. Questions are not stored.
     * For a follow-up, the page sends the last few questions and answers of
     * the conversation as `history`; it counts as one question.
     *
     * 503 when the assistant is off or the model fails, 429 when today's
     * questions are used up or the model is busy; `reason` says which.
     */
    public function __invoke(Request $request, DataAssistant $assistant, DashboardStats $stats): JsonResponse
    {
        $validated = $request->validate([
            /** The question, 3 to 300 characters. */
            'question' => ['required', 'string', 'min:3', 'max:300'],
            /** The conversation so far, oldest first: at most 6 messages (3 questions and their answers). */
            'history' => ['sometimes', 'array', 'max:6'],
            'history.*.role' => ['required', 'string', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:1000'],
        ]);
        /** @var list<array{role: 'user'|'assistant', content: string}> $history */
        $history = array_values(array_map(
            fn (array $turn): array => ['role' => $turn['role'], 'content' => $turn['content']],
            $validated['history'] ?? [],
        ));

        try {
            $result = $assistant->ask($validated['question'], $history);
        } catch (AiUnavailable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'reason' => $e->reason,
            ], in_array($e->reason, ['limit', 'busy'], true) ? 429 : 503);
        }

        return response()->json([
            'data' => [
                'question' => $validated['question'],
                'answer' => $result['answer'],
                'generated' => true,
                'model' => $result['model'],
                'cached' => $result['cached'],
                'queries' => $result['queries'],
            ],
            'meta' => $stats->meta(),
        ])->header('Cache-Control', 'no-store');
    }
}
