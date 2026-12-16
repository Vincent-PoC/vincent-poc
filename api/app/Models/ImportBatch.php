<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One import run (table "imports").
 *
 * @property int $id
 * @property string $filename
 * @property string $status
 * @property int $rows_read
 * @property int $rows_imported
 * @property array<string, int>|null $issue_counts
 * @property string|null $health_score
 * @property string|null $error
 * @property string|null $file_hash
 * @property array<string, mixed>|null $comparison
 * @property array<string, mixed>|null $carried_fixes
 * @property int|null $edit_of the import an edit of the live data was made from
 * @property array{from_import: int, kept_licences: int, kept_rows: int}|null $merge set when an upload was merged into the live data
 * @property Carbon|null $confirmed_at
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class ImportBatch extends Model
{
    public const STATUS_RUNNING = 'running';

    /** Staged: rows stored and compared, waiting for the admin to confirm or discard. */
    public const STATUS_PENDING = 'pending';

    /** Confirmed. The latest completed import is the live one. */
    public const STATUS_COMPLETED = 'completed';

    /** Was live until the admin restored the import before it. */
    public const STATUS_ROLLED_BACK = 'rolled_back';

    public const STATUS_DISCARDED = 'discarded';

    public const STATUS_FAILED = 'failed';

    protected $table = 'imports';

    protected $fillable = [
        'filename', 'status', 'rows_read', 'rows_imported', 'issue_counts',
        'health_score', 'error', 'file_hash', 'comparison', 'carried_fixes', 'edit_of', 'merge', 'started_at', 'finished_at', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_counts' => 'array',
            'health_score' => 'decimal:1',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'comparison' => 'array',
            'carried_fixes' => 'array',
            'merge' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * The batch as the admin API returns it.
     *
     * @return array<string, mixed>
     */
    public static function present(self $batch): array
    {
        return [
            'id' => $batch->id,
            'filename' => $batch->filename,
            'status' => $batch->status,
            'rows_read' => (int) $batch->rows_read,
            'rows_imported' => (int) $batch->rows_imported,
            'issue_counts' => $batch->issue_counts,
            'health_score' => $batch->health_score === null ? null : (float) $batch->health_score,
            'error' => $batch->error,
            'started_at' => $batch->started_at->toIso8601String(),
            'finished_at' => $batch->finished_at?->toIso8601String(),
            'confirmed_at' => $batch->confirmed_at?->toIso8601String(),
            'carried_fixes' => $batch->carried_fixes,
            'edit_of' => $batch->edit_of === null ? null : (int) $batch->edit_of,
            'merge' => $batch->merge,
        ];
    }

    /**
     * @return HasMany<ImportIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(ImportIssue::class, 'import_id');
    }
}
