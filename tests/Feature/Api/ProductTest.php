<?php

namespace Tests\Feature\Api;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * API v1 — Product listing and detail.
 *
 *     GET /api/v1/products
 *     GET /api/v1/products/{id}
 *     GET /api/v1/catalog/categories
 *     GET /api/v1/catalog/brands
 */
class ProductTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function makeProduct(array $overrides = []): Product
    {
        $seller = $this->makeSeller();
        $category = $this->makeCategory();

        return Product::create(array_merge([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'name' => 'Widget '.substr(uniqid(), -6),
            'slug' => 'widget-'.uniqid(),
            'description' => 'Test product',
            'price' => 49.99,
            'discount_price' => null,
            'stock' => 10,
            'sku' => 'SKU-'.strtoupper(substr(uniqid(), -6)),
            'is_active' => true,
        ], $overrides));
    }

    public function test_guest_can_list_products(): void
    {
        $this->makeProduct(['name' => 'Alpha Widget']);
        $this->makeProduct(['name' => 'Beta Widget']);

        $response = $this->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'per_page', 'total'])
            ->assertJsonCount(2, 'data');
    }

    public function test_product_list_supports_pagination(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->makeProduct();
        }

        $response = $this->getJson('/api/v1/products?per_page=10&page=1');

        $response->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 15)
            ->assertJsonPath('last_page', 2);
    }

    public function test_product_list_can_search_by_name(): void
    {
        $this->makeProduct(['name' => 'Velvet Boots']);
        $this->makeProduct(['name' => 'Canvas Slippers']);

        $response = $this->getJson('/api/v1/products?search=velvet');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Velvet Boots');
    }

    public function test_product_list_can_filter_by_category(): void
    {
        $shoes = $this->makeCategory(null, ['name' => 'Shoes', 'slug' => 'shoes']);
        $hats = $this->makeCategory(null, ['name' => 'Hats', 'slug' => 'hats']);

        $this->makeProduct(['category_id' => $shoes->id, 'name' => 'Red Shoes']);
        $this->makeProduct(['category_id' => $hats->id, 'name' => 'Blue Hat']);

        $response = $this->getJson('/api/v1/products?category=shoes');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Red Shoes');
    }

    public function test_product_list_can_sort_by_price(): void
    {
        $this->makeProduct(['name' => 'Cheap', 'price' => 10]);
        $this->makeProduct(['name' => 'Mid', 'price' => 50]);
        $this->makeProduct(['name' => 'Expensive', 'price' => 90]);

        $response = $this->getJson('/api/v1/products?sort=price_asc');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertSame(['Cheap', 'Mid', 'Expensive'], $names);
    }

    public function test_guest_can_get_single_product(): void
    {
        $product = $this->makeProduct(['name' => 'Suede Boots']);

        $response = $this->getJson("/api/v1/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', 'Suede Boots');
    }

    public function test_product_not_found_returns_404(): void
    {
        $this->getJson('/api/v1/products/99999')->assertNotFound();
    }

    public function test_inactive_product_is_hidden(): void
    {
        $this->makeProduct(['name' => 'Hidden', 'is_active' => false]);

        $this->getJson('/api/v1/products')->assertJsonCount(0, 'data');
    }

    public function test_guest_can_list_categories(): void
    {
        $this->makeCategory(null, ['name' => 'Electronics', 'slug' => 'electronics']);
        $this->makeCategory(null, ['name' => 'Clothing', 'slug' => 'clothing']);

        $response = $this->getJson('/api/v1/catalog/categories');

        $response->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_guest_can_list_brands(): void
    {
        Brand::create(['name' => 'Nike', 'slug' => 'nike', 'is_active' => true]);
        Brand::create(['name' => 'Adidas', 'slug' => 'adidas', 'is_active' => true]);

        $response = $this->getJson('/api/v1/catalog/brands');

        $response->assertOk()
            ->assertJsonCount(2, 'data');
    }
}