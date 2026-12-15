<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\DeletesPublicFiles;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandController extends Controller
{
    use DeletesPublicFiles;

    public function index(): View
    {
        $brands = Brand::withCount('categories')->latest()->paginate(20);
        return view('admin.brands.index', compact('brands'));
    }

    public function create(): View
    {
        return view('admin.brands.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateBrand($request);
        $data['slug'] = $this->generateSlug($request->name, $request->input('slug'));

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('brands', 'public');
        }

        Brand::create($data);

        return redirect()->route('admin.brands.index')->with('success', 'Brand created successfully.');
    }

    public function edit(int $id): View
    {
        $brand = Brand::findOrFail($id);
        return view('admin.brands.edit', compact('brand'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $brand = Brand::findOrFail($id);
        $data = $this->validateBrand($request);
        $data['slug'] = $this->generateSlug($request->name, $request->input('slug'), $brand->id);

        if ($request->hasFile('logo')) {
            $this->deletePublicFile($brand->logo);
            $data['logo'] = $request->file('logo')->store('brands', 'public');
        }

        $brand->update($data);

        return redirect()->route('admin.brands.index')->with('success', 'Brand updated successfully.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $brand = Brand::findOrFail($id);

        if ($brand->categories()->exists()) {
            return redirect()->back()->with('error', 'Cannot delete a brand that has categories.');
        }

        $this->deletePublicFile($brand->logo);

        $brand->delete();

        return redirect()->route('admin.brands.index')->with('success', 'Brand deleted successfully.');
    }

    protected function validateBrand(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'is_active' => ['boolean'],
        ]);
    }

    protected function generateSlug(string $name, ?string $slug, int $excludeId = 0): string
    {
        $base = $slug ?: \Illuminate\Support\Str::slug($name);
        $original = $base;
        $i = 1;

        while (Brand::where('slug', $base)->where('id', '!=', $excludeId)->exists()) {
            $base = $original . '-' . (++$i);
        }

        return $base;
    }
}