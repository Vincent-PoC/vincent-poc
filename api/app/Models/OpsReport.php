<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A CI run's summary for the CloudOps dashboard (see OpsReportRequest).
 *
 * @property int $id
 * @property string $source
 * @property int $run_id
 * @property string $run_url
 * @property string $commit
 * @property Carbon $run_at
 * @property array<string, mixed> $summary
 * @property Carbon $created_at
 */
class OpsReport extends Model
{
    /** Reports older than this are pruned when a new one arrives. */
    public const KEEP_DAYS = 90;

    protected $fillable = ['source', 'run_id', 'run_url', 'commit', 'run_at', 'summary'];

    protected function casts(): array
    {
        return [
            'run_id' => 'integer',
            'run_at' => 'datetime',
            'summary' => 'array',
        ];
    }

    /** @return array<string, mixed> */
    public static function present(self $report): array
    {
        return [
            'source' => $report->source,
            'run_id' => $report->run_id,
            'run_url' => $report->run_url,
            'commit' => $report->commit,
            'run_at' => $report->run_at->toIso8601String(),
            'received_at' => $report->created_at->toIso8601String(),
            'summary' => $report->summary,
        ];
    }
}
