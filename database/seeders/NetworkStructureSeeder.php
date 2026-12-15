<?php

namespace Database\Seeders;

use App\Models\NetworkStructure;
use Illuminate\Database\Seeder;

/**
 * OI-5 — seed the 10 network structures from master prompt §12.
 *
 * Binary is active by default (the only fully-implemented structure).
 * The other 9 are registered as inactive placeholders with their
 * independent settings skeleton (§12: «هر طرح باید تنظیمات مستقل داشته باشد»).
 *
 * A structure being active does NOT mean actual payouts are permitted —
 * that is governed by rate settings and the reward engine's caps (§13.1).
 */
class NetworkStructureSeeder extends Seeder
{
    public function run(): void
    {
        $structures = [
            [
                'slug' => 'binary',
                'name' => 'Binary',
                'description' => 'Two-branch binary tree with pair and balance bonuses.',
                'is_active' => true,
                'config' => [
                    'upline_depth' => 7,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'unilevel',
                'name' => 'Unilevel',
                'description' => 'Single-chain upline with team sales commissions.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 12,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'matrix',
                'name' => 'Matrix',
                'description' => 'Fixed-width matrix (e.g. 2x5, 3x6) with cell and row bonuses.',
                'is_active' => false,
                'config' => [
                    'width' => 2,
                    'depth' => 5,
                    'carry_forward' => false,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'xplan',
                'name' => 'X-Plan',
                'description' => 'Dual-upline (left + right) with matrix and personal bonuses.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 7,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'genealogy',
                'name' => 'Genealogy',
                'description' => 'Full genealogy tree with depth-based commissions.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 10,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'three_tier',
                'name' => 'Three-Tier',
                'description' => 'Three-level commission (Level 1/2/3) with flat percentages.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 3,
                    'carry_forward' => false,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'hybrid',
                'name' => 'Hybrid',
                'description' => 'Combination of two or more structures (e.g. binary + unilevel).',
                'is_active' => false,
                'config' => [
                    'components' => ['binary', 'unilevel'],
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'double_binary',
                'name' => 'Double Binary',
                'description' => 'Two independent binary trees (e.g. left-tree + right-tree).',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 10,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'cyclical',
                'name' => 'Cyclical / Checkered',
                'description' => 'Cycle-based (rank-up) with checkered placement.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 7,
                    'carry_forward' => false,
                    'cap' => null,
                ],
            ],
            [
                'slug' => 'star',
                'name' => 'Star / Sponsor-Heavy',
                'description' => 'Sponsor-centric with heavy direct-commission weighting.',
                'is_active' => false,
                'config' => [
                    'upline_depth' => 5,
                    'carry_forward' => true,
                    'cap' => null,
                ],
            ],
        ];

        foreach ($structures as $data) {
            NetworkStructure::updateOrCreate(
                ['slug' => $data['slug']],
                $data
            );
        }
    }
}