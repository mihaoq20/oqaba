<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * AuditLog — append-only audit trail of sensitive state changes.
 *
 * The table is immutable (no UPDATE / DELETE) — mirroring the PayoutLedger
 * append-only pattern. All writes go through the static `log()` helper,
 * which captures the request context (IP, user-agent) automatically.
 */
class AuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    /**
     * The table is append-only — corrections are never made;
     * audit rows are historical records.
     */
    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            throw new RuntimeException(
                'AuditLog is append-only; audit entries cannot be updated.'
            );
        });

        static::deleting(function (self $entry): void {
            throw new RuntimeException(
                'AuditLog is append-only; audit entries cannot be deleted.'
            );
        });
    }

    /**
     * Record an audit event.
     *
     * @param string             $action      Machine-readable label, e.g. 'user.created'.
     * @param User|null          $user        The actor (nullable for system events).
     * @param Model|null         $subject     The entity that changed (nullable).
     * @param array|null         $oldValues   Snapshot of the changed attributes before.
     * @param array|null         $newValues   Snapshot of the changed attributes after.
     */
    public static function log(
        string $action,
        ?User $user = null,
        ?Model $subject = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): self {
        /** @var Request|null $request */
        $request = request();

        return static::create([
            'user_id'      => $user?->id,
            'action'       => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id'   => $subject?->getKey(),
            'old_values'   => $oldValues,
            'new_values'   => $newValues,
            'ip_address'   => $request?->ip(),
            'user_agent'   => $request?->userAgent(),
        ]);
    }

    /**
     * The user who triggered this event (nullable for system actions).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The entity that was changed (polymorphic).
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}