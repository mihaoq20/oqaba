<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StoreController extends Controller
{
    /**
     * Display the product listing (home page).
     */
    public function index(Request $request): View
    {
        $query = Product::with(['category', 'images'])->where('is_active', true);

        // Filter by category
        if ($request->filled('category')) {
            $query->whereHas('category', fn($q) => $q->where('slug', $request->category));
        }

        // Filter by brand
        if ($request->filled('brand')) {
            $query->whereHas('category.brand', fn($q) => $q->where('slug', $request->brand));
        }

        // Search
        if ($request->filled('search')) {
            $query->where(fn($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('description', 'like', "%{$request->search}%")
            );
        }

        // Sort
        $sort = $request->input('sort', 'newest');
        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'name' => $query->orderBy('name'),
            default => $query->latest(),
        };

        $products = $query->paginate(12)->withQueryString();
        $categories = Category::with('brand')->where('is_active', true)->get();
        $brands = Brand::where('is_active', true)->get();

        return view('store.index', compact('products', 'categories', 'brands'));
    }

    /**
     * Display a single product.
     */
    public function show(string $slug): View
    {
        $product = Product::with(['category.brand', 'images', 'seller'])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $relatedProducts = Product::with('images')
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
            ->limit(4)
            ->get();

        return view('store.show', compact('product', 'relatedProducts'));
    }
}