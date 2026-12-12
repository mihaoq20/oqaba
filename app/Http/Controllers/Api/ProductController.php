<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductController extends Controller
{
    /**
     * List active products with filtering, sorting and pagination.
     * Uses select() scoping to avoid loading unnecessary columns.
     */
    public function index(Request $request): LengthAwarePaginator
    {
        $query = Product::select([
            'id', 'category_id', 'seller_id', 'name', 'slug',
            'price', 'discount_price', 'stock', 'sku', 'is_active', 'created_at',
        ])
            ->with(['category:id,name,slug,brand_id', 'images:id,product_id,url,sort_order'])
            ->where('is_active', true);

        if ($request->filled('search')) {
            $term = (string) $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category));
        }

        if ($request->filled('brand')) {
            $query->whereHas('category.brand', fn ($q) => $q->where('slug', $request->brand));
        }

        $permitted = (int) min(max($request->input('per_page', 12), 1), 100);

        match ($request->input('sort', 'newest')) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'name' => $query->orderBy('name'),
            default => $query->latest(),
        };

        return $query->paginate($permitted)->withQueryString();
    }

    /**
     * Show a single active product.
     */
    public function show(int $id): JsonResponse
    {
        $product = Product::with(['category.brand', 'images'])
            ->where('is_active', true)
            ->findOrFail($id);

        return response()->json(['data' => $product]);
    }
}
