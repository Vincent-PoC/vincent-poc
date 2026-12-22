<?php

namespace App\Models;

use App\Import\LicenceImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One check of ST's website for a newer licence register (table "st_checks").
 *
 * @property int $id
 * @property string $status changed, unchanged or failed
 * @property string|null $file_hash
 * @property int|null $rows
 * @property int|null $against_import_id the live import it was compared with
 * @property array<string, mixed>|null $result licence counts and totals from the comparison
 * @property string|null $content the fetched CSV, base64, kept on the latest check that found changes
 * @property string|null $error
 * @property string|null $run_url
 * @property Carbon $checked_at
 */
class StCheck extends Model
{
    public const STATUS_CHANGED = 'changed';

    public const STATUS_UNCHANGED = 'unchanged';

    public const STATUS_FAILED = 'failed';

    protected $fillable = ['status', 'file_hash', 'rows', 'against_import_id', 'result', 'content', 'error', 'run_url', 'checked_at'];

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * The check as the admin API returns it.
     *
     * @return array<string, mixed>
     */
    public static function present(self $check): array
    {
        $live = LicenceImporter::live();

        return [
            'id' => $check->id,
            'status' => $check->status,
            'checked_at' => $check->checked_at->toIso8601String(),
            'rows' => $check->rows,
            'against_import_id' => $check->against_import_id,
            // The live data changed since: the counts are against an older import.
            'stale' => $check->status !== self::STATUS_FAILED && $check->against_import_id !== $live?->id,
            'licences' => $check->result['licences'] ?? null,
            'totals' => $check->result['totals'] ?? null,
            'error' => $check->error,
            'run_url' => $check->run_url,
            // This check's data was reviewed and confirmed: it is the live import.
            'imported' => $check->file_hash !== null && $check->file_hash === $live?->file_hash,
            'can_review' => $check->status === self::STATUS_CHANGED && $check->content !== null && $check->file_hash !== $live?->file_hash,
        ];
    }
}
