<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class CatalogController extends Controller
{
    /**
     * List all active categories with their brand.
     * Cached for 10 minutes to reduce DB load on hot endpoints.
     */
    public function categories(): JsonResponse
    {
        $categories = Cache::remember('catalog.categories', 600, function () {
            return Category::with('brand:id,name,slug')
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        });

        return response()->json(['data' => $categories]);
    }

    /**
     * List all active brands with their categories.
     * Cached for 10 minutes to reduce DB load on hot endpoints.
     */
    public function brands(): JsonResponse
    {
        $brands = Cache::remember('catalog.brands', 600, function () {
            return Brand::with('categories:id,name,slug,brand_id')
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        });

        return response()->json(['data' => $brands]);
    }
}
