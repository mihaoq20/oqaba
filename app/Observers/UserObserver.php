<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\User;

/**
 * UserObserver — writes an AuditLog row on every sensitive user event.
 *
 * `created`  → 'user.created'
 * `updated`  → 'user.updated' (only when a sensitive field actually changed)
 * `deleted`  → 'user.deleted'
 *
 * Sensitive fields that trigger an audit row on update:
 *   name, email, phone, role_id, referred_by, balance
 *
 * Non-sensitive fields (password, remember_token, email_verified_at) are
 * excluded from the audit snapshot to avoid logging credential material.
 */
class UserObserver
{
    /**
     * Fields that trigger an audit entry when changed.
     *
     * @var string[]
     */
    private const AUDITED_FIELDS = [
        'name',
        'email',
        'phone',
        'role_id',
        'referred_by',
        'balance',
    ];

    public function created(User $user): void
    {
        AuditLog::log(
            action: 'user.created',
            user: auth()->user(),
            subject: $user,
            newValues: $this->snapshot($user, self::AUDITED_FIELDS),
        );
    }

    public function updated(User $user): void
    {
        // Only write an audit row if a sensitive field actually changed.
        $changed = array_intersect(
            self::AUDITED_FIELDS,
            array_keys($user->getChanges())
        );

        if (empty($changed)) {
            return;
        }

        $oldSnapshot = [];
        $newSnapshot = [];

        foreach ($changed as $field) {
            $oldSnapshot[$field] = $user->getOriginal($field);
            $newSnapshot[$field] = $user->getAttribute($field);
        }

        AuditLog::log(
            action: 'user.updated',
            user: auth()->user(),
            subject: $user,
            oldValues: $oldSnapshot,
            newValues: $newSnapshot,
        );
    }

    public function deleted(User $user): void
    {
        AuditLog::log(
            action: 'user.deleted',
            user: auth()->user(),
            subject: $user,
            oldValues: $this->snapshot($user, self::AUDITED_FIELDS),
        );
    }

    /**
     * Build a snapshot of the specified attributes on the model.
     *
     * @param array<int, string> $fields
     * @return array<string, mixed>
     */
    private function snapshot(User $user, array $fields): array
    {
        $snapshot = [];
        foreach ($fields as $field) {
            $snapshot[$field] = $user->getAttribute($field);
        }
        return $snapshot;
    }
}