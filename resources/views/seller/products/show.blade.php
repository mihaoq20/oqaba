<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Product Details</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="flex items-center justify-between">
                <a href="{{ route('seller.products.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700">&larr; Back to Products</a>
                <div class="flex gap-3">
                    <a href="{{ route('seller.products.edit', $product->id) }}" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700 transition">Edit</a>
                    <form method="POST" action="{{ route('seller.products.destroy', $product->id) }}" onsubmit="return confirm('Are you sure you want to delete this product?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-md hover:bg-red-700 transition">Delete</button>
                    </form>
                </div>
            </div>
            <div class="bg-white shadow-sm rounded-lg overflow-hidden">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 p-6">
                    <!-- Images -->
                    <div>
                        @if($product->images->isNotEmpty())
                            <img src="{{ asset('storage/' . $product->images->first()->image) }}" alt="{{ $product->name }}" class="w-full h-72 object-cover rounded-lg bg-gray-100">
                            @if($product->images->count() > 1)
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @foreach($product->images as $img)
                                        <img src="{{ asset('storage/' . $img->image) }}" alt="{{ $product->name }}" class="h-16 w-16 object-cover rounded-md bg-gray-100">
                                    @endforeach
                                </div>
                            @endif
                        @else
                            <div class="w-full h-72 flex items-center justify-center rounded-lg bg-gray-100 text-gray-400">
                                <svg class="h-16 w-16" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                            </div>
                        @endif
                    </div>
                    <!-- Details -->
                    <div class="space-y-5">
                        <div>
                            <h3 class="text-2xl font-semibold text-gray-900">{{ $product->name }}</h3>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium mt-2
                                {{ $product->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                {{ $product->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">SKU</p>
                                <p class="text-sm text-gray-900">{{ $product->sku ?? '—' }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Category</p>
                                <p class="text-sm text-gray-900">{{ $product->category?->name ?? '—' }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Price</p>
                                <p class="text-sm font-semibold text-gray-900">${{ number_format($product->price, 2) }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Discount</p>
                                <p class="text-sm font-semibold text-indigo-600">{{ $product->discount_price ? '$' . number_format($product->discount_price, 2) : '—' }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium text-gray-500 uppercase">Stock</p>
                                <p class="text-sm {{ $product->stock > 0 ? 'text-green-600' : 'text-red-600' }}">{{ $product->stock ?? 0 }} in stock</p>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-gray-500 uppercase mb-1">Description</p>
                            <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ $product->description ?? 'No description.' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
