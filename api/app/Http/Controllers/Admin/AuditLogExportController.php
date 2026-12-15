<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Audit\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogExportController extends Controller
{
    private const HEADERS = ['occurred_at', 'action', 'actor', 'target', 'details', 'ip', 'user_agent'];

    /**
     * The audit log as CSV, newest first (by id, the order entries were written), with the same `?action=` filter as
     * the list and no paging. Details are written as JSON. The download is
     * itself recorded (`audit.exported`).
     */
    public function __invoke(Request $request): StreamedResponse
    {
        $query = $request->validate([
            'action' => ['nullable', Rule::enum(AuditAction::class)],
        ]);
        $action = $query['action'] ?? null;

        /** @var User $user */
        $user = $request->user();
        Audit::record(AuditAction::AuditExported, $user, details: array_filter(['action' => $action]));

        $logs = AuditLog::query()
            ->when($action, fn ($q, string $a) => $q->where('action', $a));

        return response()->streamDownload(function () use ($logs): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel reads the file as UTF-8
            fputcsv($out, self::HEADERS, escape: '');

            foreach ($logs->lazyByIdDesc(500) as $log) {
                $entry = AuditLog::present($log);
                $entry['details'] = $entry['details'] === null ? '' : json_encode($entry['details'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                fputcsv($out, array_map(fn (string $c): string => Csv::cell($entry[$c]), self::HEADERS), escape: '');
            }

            fclose($out);
        }, 'evcs-audit-log-'.now()->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
