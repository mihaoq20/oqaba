<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * OI-3 — a versioned set of reward rates with an effective date.
 *
 * Exactly one version is active at a time; RateResolverService manages the
 * activation transactionally. The engine resolves rates from the active version
 * (falling back to the legacy `settings` map when none is active) and stamps
 * every credit with `version` via the ledger `rule_version` column.
 */
class RateVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'version',
        'effective_from',
        'rates',
        'is_active',
    ];

    protected $casts = [
        'effective_from' => 'datetime',
        'rates' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // OI-3 invariant: exactly one active version at a time. Enforced at the
        // model level (not only in RateResolverService) so a direct create() or
        // save() keeps the invariant too — activating a version deactivates the
        // rest. Bulk query updates fire no model events, so this cannot recurse.
        static::creating(function (RateVersion $version) {
            if ($version->is_active) {
                static::query()->where('is_active', true)->update(['is_active' => false]);
            }
        });

        static::updating(function (RateVersion $version) {
            if ($version->is_active && $version->isDirty('is_active')) {
                static::query()->where('is_active', true)
                    ->where('id', '!=', (int) $version->id)
                    ->update(['is_active' => false]);
            }
        });
    }

    /**
     * The currently active version (most-recent effective first), or null.
     */
    public static function active(): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}