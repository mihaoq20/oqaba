<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * OI-5 — a registered network structure (§12).
 *
 * The `network_structures` table is the registry of the 10 supported
 * structures (Binary, Unilevel, Matrix, X-Plan, Genealogy, Three-Tier,
 * Hybrid, Double Binary, Cyclical, Star). Each carries its own independent
 * settings in the `config` JSON column.
 *
 * Only one structure is `is_active` at a time. The
 * {@see \App\Services\StructureResolverService} reads this table to
 * determine which structure service to delegate to.
 */
class NetworkStructure extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'name', 'description', 'is_active', 'config'];

    protected $casts = [
        'is_active' => 'boolean',
        'config'    => 'array',
    ];

    /**
     * The currently active structure, or null if none is set.
     */
    public static function active(): ?self
    {
        return static::where('is_active', true)->first();
    }
}