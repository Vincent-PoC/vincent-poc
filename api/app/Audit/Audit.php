<?php

namespace App\Audit;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Writes the audit log: who did what, to what, when and from where. The IP
 * and browser come from the current request (none on the command line).
 * Entries older than KEEP_DAYS are pruned when a new one is written.
 */
final class Audit
{
    public const KEEP_DAYS = 365;

    /**
     * @param  array<string, mixed>  $details
     */
    public static function record(AuditAction $action, ?User $user = null, ?string $actor = null, ?string $target = null, array $details = []): AuditLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $log = AuditLog::create([
            'occurred_at' => now(),
            'action' => $action,
            'user_id' => $user?->id,
            'actor' => mb_substr($actor ?? $user->email ?? '', 0, 255) ?: null,
            'target' => $target,
            'details' => $details ?: null,
            'ip' => $request?->ip(),
            'user_agent' => $request === null ? null : (mb_substr((string) $request->userAgent(), 0, 255) ?: null),
        ]);

        DB::table('audit_logs')->where('occurred_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        return $log;
    }

    /** "import #12" */
    public static function import(ImportBatch $batch): string
    {
        return "import #{$batch->id}";
    }

    /**
     * What the log keeps about an import: the file and its numbers.
     *
     * @return array<string, mixed>
     */
    public static function importDetails(ImportBatch $batch): array
    {
        return array_filter([
            'filename' => $batch->filename,
            'rows_read' => $batch->rows_read,
            'rows_imported' => $batch->rows_imported,
            'health_score' => $batch->health_score === null ? null : (float) $batch->health_score,
            'warnings' => $batch->comparison === null ? null : count($batch->comparison['warnings'] ?? []),
            'kept_licences' => $batch->merge['kept_licences'] ?? null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
