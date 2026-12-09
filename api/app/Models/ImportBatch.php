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
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class ImportBatch extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $table = 'imports';

    protected $fillable = [
        'filename', 'status', 'rows_read', 'rows_imported', 'issue_counts',
        'health_score', 'error', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_counts' => 'array',
            'health_score' => 'decimal:1',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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
