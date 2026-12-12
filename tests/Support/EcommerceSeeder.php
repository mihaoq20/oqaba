<?php

namespace Tests\Support;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;

/**
 * Shared helpers for feature tests.
 *
 * The project ships no factories beyond UserFactory, so entities are created
 * with Model::create() using their real fillable columns. Uniq-based values
 * keep rows unique across a single test run.
 */
trait EcommerceSeeder
{
    protected function makeRole(string $name): Role
    {
        return Role::firstOrCreate(
            ['name' => $name],
            ['description' => ucfirst($name).' role']
        );
    }

    protected function makeAdmin(): User
    {
        return User::factory()->create([
            'email' => 'admin-'.uniqid().'@example.com',
            'role_id' => $this->makeRole('admin')->id,
        ]);
    }

    protected function makeSeller(): User
    {
        return User::factory()->create([
            'email' => 'seller-'.uniqid().'@example.com',
            'role_id' => $this->makeRole('seller')->id,
        ]);
    }

    protected function makePartner(): User
    {
        return User::factory()->create([
            'email' => 'partner-'.uniqid().'@example.com',
            'role_id' => $this->makeRole('partner')->id,
        ]);
    }

    protected function makeCustomer(): User
    {
        return User::factory()->create([
            'email' => 'customer-'.uniqid().'@example.com',
            'role_id' => $this->makeRole('customer')->id,
        ]);
    }

    protected function makeBrand(): Brand
    {
        return Brand::create([
            'name' => 'Acme '.substr(uniqid(), -6),
            'slug' => 'acme-'.uniqid(),
            'is_active' => true,
        ]);
    }

    protected function makeCategory(?Brand $brand = null, array $overrides = []): Category
    {
        return Category::create(array_merge([
            'brand_id' => $brand?->id,
            'name' => 'Electronics',
            'slug' => 'cat-'.uniqid(),
            'is_active' => true,
        ], $overrides));
    }

    protected function makeProduct(User $seller, ?Category $category = null, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'seller_id' => $seller->id,
            'category_id' => ($category ?? $this->makeCategory())->id,
            'name' => 'Quantum Widget',
            'slug' => 'prod-'.uniqid(),
            'description' => 'A finely crafted test product.',
            'price' => 49.99,
            'discount_price' => 39.99,
            'stock' => 15,
            'sku' => 'QW-'.strtoupper(substr(uniqid(), -6)),
            'is_active' => true,
        ], $overrides));
    }

    protected function makeCart(User $user, Product $product, int $quantity = 1): Cart
    {
        $cart = Cart::where('user_id', $user->id)->first();

        if (! $cart) {
            $cart = Cart::create(['user_id' => $user->id]);
        }

        $cart->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return $cart;
    }
}