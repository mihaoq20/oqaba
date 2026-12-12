<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $query = Product::with(['category', 'seller']);

        if ($request->filled('search')) {
            $query->where(fn($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")
            );
        }

        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        $products = $query->latest()->paginate(20)->withQueryString();
        $categories = Category::all();

        return view('admin.products.index', compact('products', 'categories'));
    }

    public function create(): View
    {
        $categories = Category::where('is_active', true)->get();
        return view('admin.products.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);
        $data['seller_id'] = auth()->id();
        $data['slug'] = $this->generateSlug($request->name, $request->input('slug'));

        $product = Product::create($data);
        $this->handleImages($request, $product);

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function show(int $id): View
    {
        $product = Product::with(['category', 'seller', 'images'])->findOrFail($id);
        return view('admin.products.show', compact('product'));
    }

    public function edit(int $id): View
    {
        $product = Product::with('images')->findOrFail($id);
        $categories = Category::where('is_active', true)->get();
        return view('admin.products.edit', compact('product', 'categories'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);
        $data = $this->validateProduct($request);
        $data['slug'] = $this->generateSlug($request->name, $request->input('slug'), $product->id);

        $product->update($data);
        $this->handleImages($request, $product);

        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $product = Product::findOrFail($id);

        // Delete images from storage
        foreach ($product->images as $image) {
            if ($image->image && Storage::disk('public')->exists($image->image)) {
                Storage::disk('public')->delete($image->image);
            }
        }

        $product->images()->delete();
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', 'Product deleted successfully.');
    }

    protected function validateProduct(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'stock' => ['required', 'integer', 'min:0'],
            'sku' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ]);
    }

    protected function generateSlug(string $name, ?string $slug, int $excludeId = 0): string
    {
        $base = $slug ?: \Illuminate\Support\Str::slug($name);
        $original = $base;
        $i = 1;

        while (Product::where('slug', $base)->where('id', '!=', $excludeId)->exists()) {
            $base = $original . '-' . (++$i);
        }

        return $base;
    }

    protected function handleImages(Request $request, Product $product): void
    {
        // Remove any existing images flagged for deletion
        $removeIds = $request->input('remove_images', []);
        if (is_array($removeIds) && !empty($removeIds)) {
            $product->images()
                ->whereIn('id', $removeIds)
                ->get()
                ->each(function ($img) {
                    if ($img->image && Storage::disk('public')->exists($img->image)) {
                        Storage::disk('public')->delete($img->image);
                    }
                    $img->delete();
                });
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $file) {
                $path = $file->store('products', 'public');
                $product->images()->create([
                    'image' => $path,
                    'sort_order' => $index,
                ]);
            }
        }
    }
}