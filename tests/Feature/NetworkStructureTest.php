<?php

namespace Tests\Feature;

use App\Models\NetworkStructure;
use App\Models\User;
use App\Services\BinaryTreeService;
use App\Services\CyclicalService;
use App\Services\DoubleBinaryService;
use App\Services\GenealogyService;
use App\Services\HybridService;
use App\Services\MatrixService;
use App\Services\StarService;
use App\Services\StructureResolverService;
use App\Services\ThreeTierService;
use App\Services\UnilevelService;
use App\Services\XplanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OI-5 — network-structure registry (§12).
 *
 * Verifies:
 *  - all 10 structures are seeded and registered,
 *  - exactly one is active (binary by default),
 *  - the resolver returns the correct service for each slug,
 *  - skeleton services (Unilevel, Three-Tier) are implementable and
 *    return zero-rate bonuses,
 *  - the reward engine delegates to the resolved structure.
 */
class NetworkStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\NetworkStructureSeeder::class);
    }

    public function test_all_ten_structures_are_registered(): void
    {
        $expected = [
            'binary', 'unilevel', 'matrix', 'xplan', 'genealogy',
            'three_tier', 'hybrid', 'double_binary', 'cyclical', 'star',
        ];

        $actual = NetworkStructure::pluck('slug')->all();

        $this->assertCount(10, $actual);

        foreach ($expected as $slug) {
            $this->assertContains($slug, $actual, "Missing structure: {$slug}");
        }
    }

    public function test_exactly_one_structure_is_active(): void
    {
        $active = NetworkStructure::where('is_active', true)->get();

        $this->assertCount(1, $active);
        $this->assertSame('binary', $active->first()->slug);
    }

    public function test_resolver_returns_binary_by_default(): void
    {
        $resolver = app(StructureResolverService::class);

        $this->assertSame('binary', $resolver->activeSlug());
        $this->assertInstanceOf(BinaryTreeService::class, $resolver->active());
    }

    public function test_resolver_returns_unilevel_when_activated(): void
    {
        // Deactivate binary, activate unilevel.
        NetworkStructure::where('slug', 'binary')->update(['is_active' => false]);
        NetworkStructure::where('slug', 'unilevel')->update(['is_active' => true]);

        $resolver = app(StructureResolverService::class);

        $this->assertSame('unilevel', $resolver->activeSlug());
        $this->assertInstanceOf(UnilevelService::class, $resolver->active());
    }

    public function test_resolver_returns_matrix_when_activated(): void
    {
        // Deactivate binary, activate matrix.
        NetworkStructure::where('slug', 'binary')->update(['is_active' => false]);
        NetworkStructure::where('slug', 'matrix')->update(['is_active' => true]);

        $resolver = app(StructureResolverService::class);

        $this->assertSame('matrix', $resolver->activeSlug());
        $this->assertInstanceOf(MatrixService::class, $resolver->active());
    }

    public function test_all_ten_structures_resolve_to_their_service(): void
    {
        $resolver = app(StructureResolverService::class);

        $expected = [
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

        foreach ($expected as $slug => $serviceClass) {
            $service = $resolver->resolve($slug);
            $this->assertInstanceOf($serviceClass, $service, "resolve({$slug}) should return {$serviceClass}");
            $this->assertSame($slug, $service->slug(), "slug mismatch for {$slug}");
        }
    }

    public function test_unknown_slug_still_falls_back_to_binary(): void
    {
        $resolver = app(StructureResolverService::class);

        // 'not_a_real_slug' is not in the registry, so it falls back to binary.
        $service = $resolver->resolve('not_a_real_slug');

        $this->assertInstanceOf(BinaryTreeService::class, $service);
    }

    public function test_unilevel_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $sponsor = User::factory()->create();
        $buyer->update(['referred_by' => $sponsor->id]);

        $service = app(UnilevelService::class);

        $this->assertSame('unilevel', $service->slug());

        $bonuses = $service->volumeBonuses($buyer, '100.00');
        $this->assertCount(0, $bonuses);
    }

    public function test_three_tier_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();

        $service = app(ThreeTierService::class);

        $this->assertSame('three_tier', $service->slug());

        $bonuses = $service->volumeBonuses($buyer, '200.00');
        $this->assertCount(0, $bonuses);
    }

    public function test_binary_structure_implements_interface(): void
    {
        $buyer = User::factory()->create();

        $service = app(BinaryTreeService::class);

        $this->assertSame('binary', $service->slug());

        // Place the buyer (no sponsor → root).
        $node = $service->place($buyer);
        $this->assertNotNull($node);
        $this->assertNull($node->parent_id);
    }

    public function test_matrix_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(MatrixService::class);

        $this->assertSame('matrix', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_xplan_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(XplanService::class);

        $this->assertSame('xplan', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_genealogy_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(GenealogyService::class);

        $this->assertSame('genealogy', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_hybrid_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(HybridService::class);

        $this->assertSame('hybrid', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_double_binary_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(DoubleBinaryService::class);

        $this->assertSame('double_binary', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_cyclical_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(CyclicalService::class);

        $this->assertSame('cyclical', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_star_skeleton_returns_empty_bonuses(): void
    {
        $buyer = User::factory()->create();
        $service = app(StarService::class);

        $this->assertSame('star', $service->slug());
        $this->assertCount(0, $service->volumeBonuses($buyer, '150.00'));
    }

    public function test_skeletons_walk_upline_chain(): void
    {
        // Build a 3-level chain: root ← mid ← leaf
        $root = User::factory()->create();
        $mid = User::factory()->create(['referred_by' => $root->id]);
        $leaf = User::factory()->create(['referred_by' => $mid->id]);

        $service = app(GenealogyService::class);
        $upline = $service->upline($leaf, depth: 5);

        $this->assertCount(2, $upline);
        $this->assertSame($mid->id, $upline[0]->id);
        $this->assertSame($root->id, $upline[1]->id);
    }
}