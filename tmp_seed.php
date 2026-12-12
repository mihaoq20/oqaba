<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

DB::transaction(function () {
    $brand = \App\Models\Brand::firstOrCreate(['slug' => 'api-test-brand'], ['name' => 'API Test Brand', 'description' => 'temp']);
    $cat = \App\Models\Category::firstOrCreate(['slug' => 'api-test-cat'], ['name' => 'API Test Category', 'brand_id' => $brand->id, 'description' => 'temp']);
    \App\Models\Product::firstOrCreate(['slug' => 'api-test-product'], [
        'category_id' => $cat->id,
        'name' => 'API Test Product',
        'description' => 'temp',
        'price' => 120,
        'discount_price' => 90,
        'stock' => 10,
        'is_active' => true,
    ]);
});

$p = \App\Models\Product::where('slug', 'api-test-product')->first();
echo "SEEDED product_id=" . $p->id . " price=" . $p->price . " discount=" . $p->discount_price . " stock=" . $p->stock . "\n";
