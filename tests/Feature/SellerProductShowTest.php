<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test for the seller-facing product detail page:
 *
 *     GET /seller/products/{id}   (route: seller.products.show)
 *
 * There is no ProductFactory in the project, so entities are created with
 * Model::create() using the real fillable columns.
 */
class SellerProductShowTest extends TestCase
{
    use RefreshDatabase;

    private function makeSeller(): User
    {
        $sellerRole = Role::firstOrCreate(
            ['name' => 'seller'],
            ['description' => 'Seller role']
        );

        return User::factory()->create([
            'email' => 'seller-'.uniqid().'@example.com',
            'role_id' => $sellerRole->id,
        ]);
    }

    private function makeCategory(): Category
    {
        $slug = 'cat-'.uniqid();

        return Category::create([
            'name' => 'Electronics',
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function makeProduct(User $seller, Category $category): Product
    {
        return Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'name' => 'Quantum Widget',
            'slug' => 'quantum-widget-'.uniqid(),
            'description' => 'A finely crafted test product.',
            'price' => 49.99,
            'discount_price' => 39.99,
            'stock' => 15,
            'sku' => 'QW-'.strtoupper(uniqid()),
            'is_active' => true,
        ]);
    }

    public function test_seller_can_view_their_own_product(): void
    {
        $seller = $this->makeSeller();
        $product = $this->makeProduct($seller, $this->makeCategory());

        $this->actingAs($seller)
            ->get(route('seller.products.show', $product))
            ->assertOk()
            ->assertSee('Quantum Widget')
            ->assertSee('Electronics')
            ->assertSee('A finely crafted test product.');
    }

    public function test_seller_cannot_view_another_sellers_product(): void
    {
        $owner = $this->makeSeller();
        $product = $this->makeProduct($owner, $this->makeCategory());

        $intruder = $this->makeSeller();

        $this->actingAs($intruder)
            ->get(route('seller.products.show', $product))
            ->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('seller.products.show', 1))
            ->assertRedirect(route('login'));
    }

    public function test_seller_can_view_product_index(): void
    {
        $seller = $this->makeSeller();
        $product = $this->makeProduct($seller, $this->makeCategory());

        $this->actingAs($seller)
            ->get(route('seller.products.index'))
            ->assertOk()
            ->assertSee('Quantum Widget')
            ->assertSee('Electronics');
    }

    public function test_seller_can_open_the_create_form(): void
    {
        $seller = $this->makeSeller();
        $this->makeCategory();

        $this->actingAs($seller)
            ->get(route('seller.products.create'))
            ->assertOk()
            ->assertSee('Add Product');
    }

    public function test_seller_can_open_the_edit_form(): void
    {
        $seller = $this->makeSeller();
        $product = $this->makeProduct($seller, $this->makeCategory());

        $this->actingAs($seller)
            ->get(route('seller.products.edit', $product))
            ->assertOk()
            ->assertSee('Quantum Widget');
    }
}
