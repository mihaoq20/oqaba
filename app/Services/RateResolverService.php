<?php

namespace App\Services;

use App\Models\RateVersion;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * OI-3 — resolves reward rates from versioned, effective-date rate sets.
 *
 * Precedence for any rate key:
 *   1. the active RateVersion's `rates` map (admin-published, effective-dated);
 *   2. the legacy flat `settings` key/value map (back-compat — keeps the
 *      historical Setting-driven flow working when no version is active);
 *   3. the supplied default (usually "0").
 *
 * The service is intentionally stateless (no request-scoped memoization) so it
 * is safe as a shared container instance: every call reads the current active
 * version, so admin changes take effect immediately.
 */
class RateResolverService
{
    /**
     * The active rate version, or null when none is published.
     */
    public function activeVersion(): ?RateVersion
    {
        return RateVersion::active();
    }

    /**
     * Resolve a single reward rate to a numeric string.
     */
    public function rate(string $key, string|int $default = 0): string
    {
        $rates = (array) ($this->activeVersion()?->rates ?? []);

        if (array_key_exists($key, $rates) && $rates[$key] !== null && is_numeric($rates[$key])) {
            return (string) $rates[$key];
        }

        $legacy = Setting::get($key);
        if ($legacy !== null && is_numeric($legacy)) {
            return (string) $legacy;
        }

        return (string) $default;
    }

    /**
     * The rule-version string to stamp on ledger credits (OI-3 / §14-9).
     * Falls back to the flat `financial_rule_version` setting when no version
     * is active, so legacy credits keep their historical stamp.
     */
    public function activeVersionString(): string
    {
        return $this->activeVersion()?->version
            ?? (string) Setting::get('financial_rule_version', '1.0.0');
    }

    /**
     * Create a rate version. When `is_active` is set it becomes the active set
     * (all others are deactivated) — atomically.
     *
     * @param  array{version: string, effective_from: string, rates: array, is_active?: bool}  $data
     */
    public function create(array $data): RateVersion
    {
        $activate = (bool) ($data['is_active'] ?? false);

        return DB::transaction(function () use ($data, $activate) {
            $version = RateVersion::create([
                'version' => $data['version'],
                'effective_from' => $data['effective_from'],
                'rates' => $data['rates'] ?? [],
                'is_active' => $activate,
            ]);

            if ($activate) {
                $this->deactivateOthers((int) $version->id);
            }

            return $version;
        });
    }

    /**
     * Update a rate version; when `is_active` is sent, it activates (deactivating
     * the others) atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(RateVersion $version, array $data): RateVersion
    {
        $activating = array_key_exists('is_active', $data) && (bool) $data['is_active'];

        return DB::transaction(function () use ($version, $data, $activating) {
            foreach (['version', 'effective_from', 'rates'] as $column) {
                if (array_key_exists($column, $data)) {
                    $version->setAttribute($column, $data[$column]);
                }
            }
            $version->save();

            if ($activating) {
                $this->deactivateOthers((int) $version->id);
            }

            return $version->fresh();
        });
    }

    /**
     * Make a version the active one (deactivating the rest) atomically.
     */
    public function activate(RateVersion $version): RateVersion
    {
        return DB::transaction(function () use ($version) {
            $this->deactivateOthers((int) $version->id);
            $version->forceFill(['is_active' => true])->save();

            return $version->fresh();
        });
    }

    protected function deactivateOthers(int $keepId): void
    {
        RateVersion::query()
            ->where('is_active', true)
            ->where('id', '!=', $keepId)
            ->update(['is_active' => false]);
    }
}