<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * Phase 1 — Seller Product CRUD.
 *
 * Covers the seller-facing product create / update / delete flow, including
 * multi-image upload and removal, slug auto-generation and validation rules:
 *
 *     POST   /seller/products            (route: seller.products.store)
 *     PUT    /seller/products/{id}       (route: seller.products.update)
 *     DELETE /seller/products/{id}       (route: seller.products.destroy)
 */
class SellerProductCrudTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Quantum Widget',
            'category_id' => $this->makeCategory()->id,
            'description' => 'A finely crafted test product.',
            'price' => '49.99',
            'discount_price' => '39.99',
            'stock' => '15',
            'sku' => 'QW-1001',
            'is_active' => '1',
        ], $overrides);
    }

    public function test_seller_can_create_a_product(): void
    {
        $seller = $this->makeSeller();
        $payload = $this->validPayload();

        $response = $this->actingAs($seller)->post(route('seller.products.store'), $payload);

        $response->assertRedirect(route('seller.products.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('products', [
            'seller_id' => $seller->id,
            'name' => 'Quantum Widget',
            'price' => 49.99,
            'stock' => 15,
        ]);

        // slug is auto-generated from the name when none is supplied
        $this->assertDatabaseHas('products', ['slug' => 'quantum-widget']);
    }

    public function test_seller_can_create_a_product_with_images(): void
    {
        Storage::fake('public');

        $seller = $this->makeSeller();
        $category = $this->makeCategory();

        $response = $this->actingAs($seller)->post(route('seller.products.store'), [
            'name' => 'Imagery Product',
            'category_id' => $category->id,
            'price' => '10.00',
            'stock' => '5',
            'images' => [
                UploadedFile::fake()->image('one.jpg'),
                UploadedFile::fake()->image('two.png'),
            ],
        ]);

        $response->assertRedirect(route('seller.products.index'));

        $product = Product::where('name', 'Imagery Product')->firstOrFail();

        $this->assertCount(2, $product->images);

        $product->images->each(function ($image) {
            $this->assertNotEmpty($image->image);
            Storage::disk('public')->assertExists($image->image);
        });
    }

    public function test_seller_cannot_create_a_product_with_missing_required_fields(): void
    {
        $seller = $this->makeSeller();

        $response = $this->actingAs($seller)->post(route('seller.products.store'), [
            'name' => '',               // missing
            'category_id' => 999999,    // does not exist
            'price' => '',              // missing
            'stock' => '',              // missing
        ]);

        $response->assertRedirect()
            ->assertSessionHasErrors(['name', 'category_id', 'price', 'stock']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_discount_price_must_be_lower_than_price(): void
    {
        $seller = $this->makeSeller();

        $response = $this->actingAs($seller)->post(route('seller.products.store'), [
            'name' => 'Bad Discount',
            'category_id' => $this->makeCategory()->id,
            'price' => '10.00',
            'discount_price' => '20.00', // higher than price -> invalid
            'stock' => '5',
        ]);

        $response->assertSessionHasErrors(['discount_price']);
        $this->assertDatabaseCount('products', 0);
    }

    public function test_slug_is_made_unique_when_duplicate_names_are_submitted(): void
    {
        $seller = $this->makeSeller();
        $category = $this->makeCategory();
        $base = [
            'name' => 'Duplicate Name',
            'category_id' => $category->id,
            'price' => '1.00',
            'stock' => '1',
        ];

        $this->actingAs($seller)->post(route('seller.products.store'), $base);
        $this->actingAs($seller)->post(route('seller.products.store'), $base);

        $slugs = Product::where('name', 'Duplicate Name')->pluck('slug')->all();
        $this->assertCount(2, $slugs);
        $this->assertNotSame($slugs[0], $slugs[1]);
    }

    public function test_seller_can_update_their_own_product(): void
    {
        $seller = $this->makeSeller();
        $product = $this->makeProduct($seller, null, ['price' => 10, 'stock' => 5]);

        $response = $this->actingAs($seller)->put(route('seller.products.update', $product), [
            'name' => 'Renamed Widget',
            'category_id' => $product->category_id,
            'price' => '99.99',
            'stock' => '40',
        ]);

        $response->assertRedirect(route('seller.products.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Renamed Widget',
            'price' => 99.99,
            'stock' => 40,
        ]);
    }

    public function test_seller_cannot_update_another_sellers_product(): void
    {
        $owner = $this->makeSeller();
        $product = $this->makeProduct($owner);

        $intruder = $this->makeSeller();

        $this->actingAs($intruder)
            ->put(route('seller.products.update', $product), $this->validPayload())
            ->assertNotFound();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Quantum Widget']);
    }

    public function test_seller_can_remove_and_replace_images_on_update(): void
    {
        Storage::fake('public');

        $seller = $this->makeSeller();
        $category = $this->makeCategory();

        $existing = Product::create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'name' => 'Gallery Product',
            'slug' => 'gallery-'.uniqid(),
            'price' => 5,
            'stock' => 3,
        ]);
        $oldImage = $existing->images()->create(['image' => 'products/old.jpg', 'sort_order' => 0]);
        Storage::disk('public')->put('products/old.jpg', 'x');

        $response = $this->actingAs($seller)->put(route('seller.products.update', $existing), [
            'name' => 'Gallery Product',
            'category_id' => $category->id,
            'price' => 5,
            'stock' => 3,
            'remove_images' => [$oldImage->id],
            'images' => [UploadedFile::fake()->image('fresh.jpg')],
        ]);

        $response->assertRedirect(route('seller.products.index'));

        $this->assertDatabaseMissing('product_images', ['id' => $oldImage->id]);
        Storage::disk('public')->assertMissing('products/old.jpg');
        $this->assertDatabaseCount('product_images', 1);
        $this->assertEquals('Gallery Product', $existing->fresh()->name);
    }

    public function test_seller_can_delete_their_own_product(): void
    {
        Storage::fake('public');

        $seller = $this->makeSeller();
        $product = $this->makeProduct($seller);
        $image = $product->images()->create(['image' => 'products/attached.jpg', 'sort_order' => 0]);
        Storage::disk('public')->put('products/attached.jpg', 'x');

        $response = $this->actingAs($seller)->delete(route('seller.products.destroy', $product));

        $response->assertRedirect(route('seller.products.index'))->assertSessionHas('success');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing('products/attached.jpg');
    }

    public function test_seller_cannot_delete_another_sellers_product(): void
    {
        $owner = $this->makeSeller();
        $product = $this->makeProduct($owner);

        $intruder = $this->makeSeller();

        $this->actingAs($intruder)
            ->delete(route('seller.products.destroy', $product))
            ->assertNotFound();

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_guest_cannot_access_the_create_form(): void
    {
        $this->get(route('seller.products.create'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_cannot_access_seller_product_routes(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('seller.products.index'))
            ->assertForbidden();
    }
}