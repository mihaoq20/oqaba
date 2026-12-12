<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * Phase 2 — Public storefront.
 *
 * Guest-facing catalog browsing: listing with category / brand filters,
 * search, price sorting, the "no results" empty state, and the product
 * detail page (with related products and 404 handling).
 *
 *     GET /store                       (route: store.index)
 *     GET /store/product/{slug}        (route: store.show)
 */
class StorefrontTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private ?User $seller = null;

    private function seller(): User
    {
        return $this->seller ??= $this->makeSeller();
    }

    private function brand(string $name = 'Brand A', ?string $slug = null): Brand
    {
        return Brand::create([
            'name' => $name,
            'slug' => $slug ?? Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function category(string $name = 'Category A', ?string $slug = null, ?Brand $brand = null): Category
    {
        return Category::create([
            'brand_id' => $brand?->id,
            'name' => $name,
            'slug' => $slug ?? Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function product(Category $category, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'seller_id' => $this->seller()->id,
            'category_id' => $category->id,
            'name' => 'Widget '.substr(uniqid(), -6),
            'slug' => 'widget-'.uniqid(),
            'description' => 'A finely crafted test product.',
            'price' => 49.99,
            'discount_price' => null,
            'stock' => 10,
            'sku' => 'SKU-'.strtoupper(substr(uniqid(), -6)),
            'is_active' => true,
        ], $overrides));
    }

    // -----------------------------------------------------------------
    // store.index
    // -----------------------------------------------------------------

    public function test_guest_can_browse_the_product_list(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Red Shoes']);
        $this->product($category, ['name' => 'Blue Shoes']);

        $response = $this->get(route('store.index'));

        $response->assertOk()
            ->assertSee('Red Shoes')
            ->assertSee('Blue Shoes')
            ->assertViewHas('products', fn ($p) => $p->count() === 2);
    }

    public function test_index_does_not_show_inactive_products(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Visible Pair']);
        $this->product($category, ['name' => 'Hidden Pair', 'is_active' => false]);

        $this->get(route('store.index'))
            ->assertOk()
            ->assertSee('Visible Pair')
            ->assertDontSee('Hidden Pair')
            ->assertViewHas('products', fn ($p) => $p->count() === 1);
    }

    public function test_index_can_filter_products_by_category(): void
    {
        $shoes = $this->category('Shoes', 'shoes');
        $hats = $this->category('Hats', 'hats');
        $this->product($shoes, ['name' => 'Red Shoes']);
        $this->product($hats, ['name' => 'Blue Hat']);

        $this->get(route('store.index', ['category' => 'shoes']))
            ->assertOk()
            ->assertSee('Red Shoes')
            ->assertDontSee('Blue Hat');
    }

    public function test_index_can_filter_products_by_brand(): void
    {
        $nike = $this->brand('Nike', 'nike');
        $adidas = $this->brand('Adidas', 'adidas');
        $shoes = $this->category('Shoes', 'shoes', $nike);
        $hats = $this->category('Hats', 'hats', $adidas);
        $this->product($shoes, ['name' => 'Nike Shoes']);
        $this->product($hats, ['name' => 'Adidas Hat']);

        $this->get(route('store.index', ['brand' => 'nike']))
            ->assertOk()
            ->assertSee('Nike Shoes')
            ->assertDontSee('Adidas Hat');
    }

    public function test_index_can_search_products_by_name(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Velvet Boots']);
        $this->product($category, ['name' => 'Canvas Slippers']);

        $this->get(route('store.index', ['search' => 'velvet']))
            ->assertOk()
            ->assertSee('Velvet Boots')
            ->assertDontSee('Canvas Slippers');
    }

    public function test_index_can_search_products_by_description(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Model X', 'description' => 'featherlight running shoe']);
        $this->product($category, ['name' => 'Model Y', 'description' => 'classic leather boot']);

        $this->get(route('store.index', ['search' => 'featherlight']))
            ->assertOk()
            ->assertSee('Model X')
            ->assertDontSee('Model Y');
    }

    public function test_index_can_sort_products_by_price(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Cheap', 'price' => 10]);
        $this->product($category, ['name' => 'Mid', 'price' => 50]);
        $this->product($category, ['name' => 'Expensive', 'price' => 90]);

        $this->get(route('store.index', ['sort' => 'price_asc']))
            ->assertOk()
            ->assertViewHas('products', fn ($p) => collect($p->items())->pluck('name')->all() === ['Cheap', 'Mid', 'Expensive']);

        $this->get(route('store.index', ['sort' => 'price_desc']))
            ->assertOk()
            ->assertViewHas('products', fn ($p) => collect($p->items())->pluck('name')->all() === ['Expensive', 'Mid', 'Cheap']);
    }

    public function test_index_shows_no_products_message_when_empty(): void
    {
        $this->get(route('store.index'))
            ->assertOk()
            ->assertSee('No products found');
    }

    // -----------------------------------------------------------------
    // store.show
    // -----------------------------------------------------------------

    public function test_store_show_displays_product_details(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $product = $this->product($category, [
            'name' => 'Suede Boots',
            'slug' => 'suede-boots',
            'description' => 'Handcrafted suede boots',
            'price' => 129.99,
        ]);

        $this->get(route('store.show', $product->slug))
            ->assertOk()
            ->assertSee('Suede Boots')
            ->assertSee('Handcrafted suede boots')
            ->assertViewHas('product', fn ($p) => $p->is($product));
    }

    public function test_store_show_returns_404_for_unknown_slug(): void
    {
        $this->get(route('store.show', 'does-not-exist'))
            ->assertNotFound();
    }

    public function test_store_show_hides_inactive_product(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $product = $this->product($category, ['name' => 'Secret Pair', 'slug' => 'secret-pair', 'is_active' => false]);

        $this->get(route('store.show', $product->slug))
            ->assertNotFound();
    }

    public function test_store_show_shows_related_products_from_same_category(): void
    {
        $category = $this->category('Shoes', 'shoes');
        $this->product($category, ['name' => 'Suede Boots', 'slug' => 'suede-boots']);
        $this->product($category, ['name' => 'Leather Loafers', 'slug' => 'leather-loafers']);

        $this->get(route('store.show', 'suede-boots'))
            ->assertOk()
            ->assertSee('Suede Boots')
            ->assertSee('Leather Loafers')
            ->assertViewHas('relatedProducts', fn ($p) => $p->count() === 1);
    }
}