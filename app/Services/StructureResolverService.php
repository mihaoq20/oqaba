<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\NetworkStructure;
use App\Models\Setting;

/**
 * OI-5 — resolves which network structure is active and returns the
 * corresponding service instance (§12).
 *
 * Resolution order:
 *  1. The single `is_active = true` row in `network_structures`.
 *  2. Fallback: the `active_network_structure` setting (slug string).
 *  3. Default: 'binary' (the only fully-implemented structure).
 *
 * The service instance is resolved from the container using a
 * `NetworkStructureInterface` binding keyed by slug. Unknown slugs
 * fall back to binary with a warning log.
 */
class StructureResolverService
{
    /**
     * The default structure slug when no active row or setting is found.
     */
    public const DEFAULT_SLUG = 'binary';

    /**
     * The currently active structure slug.
     */
    public function activeSlug(): string
    {
        $row = NetworkStructure::active();

        if ($row) {
            return $row->slug;
        }

        $setting = Setting::get('active_network_structure', self::DEFAULT_SLUG);

        return (string) $setting;
    }

    /**
     * Resolve the active structure's service instance.
     */
    public function active(): NetworkStructureInterface
    {
        return $this->resolve($this->activeSlug());
    }

    /**
     * Resolve a structure service by slug.
     *
     * @throws \InvalidArgumentException if the slug is unknown and no fallback exists.
     */
    public function resolve(string $slug): NetworkStructureInterface
    {
        $map = $this->registry();

        if (! isset($map[$slug])) {
            \Log::warning("Unknown network structure slug '{$slug}', falling back to binary.");
            $slug = self::DEFAULT_SLUG;
        }

        return app($map[$slug]);
    }

    /**
     * The slug → service-class registry.
     *
     * All 10 structures (§12) have a service implementation:
     *  - binary: fully implemented (pair + balance bonuses)
     *  - unilevel, three_tier: skeleton (zero rates)
     *  - matrix, xplan, genealogy, hybrid, double_binary, cyclical, star:
     *    skeleton (zero rates, upline walk functional)
     *
     * @return array<string, class-string<NetworkStructureInterface>>
     */
    protected function registry(): array
    {
        return [
            'binary'        => BinaryTreeService::class,
            'unilevel'      => UnilevelService::class,
            'three_tier'    => ThreeTierService::class,
            'matrix'        => MatrixService::class,
            'xplan'         => XplanService::class,
            'genealogy'     => GenealogyService::class,
            'hybrid'        => HybridService::class,
            'double_binary' => DoubleBinaryService::class,
            'cyclical'      => CyclicalService::class,
            'star'          => StarService::class,
        ];
    }
}