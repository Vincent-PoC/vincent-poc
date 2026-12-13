<?php

namespace App\Models;

use App\Audit\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One audit log entry. Append only: a saved entry cannot be changed or
 * deleted through the model (old entries are pruned with a query, see
 * App\Audit\Audit).
 *
 * @property int $id
 * @property Carbon $occurred_at
 * @property AuditAction $action
 * @property int|null $user_id
 * @property string|null $actor
 * @property string|null $target
 * @property array<string, mixed>|null $details
 * @property string|null $ip
 * @property string|null $user_agent
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['occurred_at', 'action', 'user_id', 'actor', 'target', 'details', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'action' => AuditAction::class,
            'details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted'));
    }

    /**
     * The entry as the admin API returns it.
     *
     * @return array<string, mixed>
     */
    public static function present(self $log): array
    {
        return [
            'id' => $log->id,
            'occurred_at' => $log->occurred_at->toIso8601String(),
            'action' => $log->action->value,
            'actor' => $log->actor,
            'target' => $log->target,
            'details' => $log->details,
            'ip' => $log->ip,
            'user_agent' => $log->user_agent,
        ];
    }
}
