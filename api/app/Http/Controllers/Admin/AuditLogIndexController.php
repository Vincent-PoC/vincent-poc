<?php

namespace App\Http\Controllers\Admin;

use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuditLogIndexController extends Controller
{
    /**
     * The audit log, newest first: logins (failed ones too), log-outs and
     * every import action, with who, what, when and the IP address. Filter by
     * action (`?action=import.confirmed`). Entries are kept for a year.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->validate([
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = AuditLog::query()
            ->when($query['action'] ?? null, fn ($q, string $action) => $q->where('action', $action))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate((int) ($query['per_page'] ?? 50));

        return response()->json([
            'data' => array_map(AuditLog::present(...), $page->items()),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
                'actions' => array_map(fn (AuditAction $a): string => $a->value, AuditAction::cases()),
            ],
        ]);
    }
}
