<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $product->name }}</h2>
            <div class="space-x-2">
                <a href="{{ route('admin.products.edit', $product->id) }}" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700 transition">Edit</a>
                <a href="{{ route('admin.products.index') }}" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-200 transition">Back</a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            {{-- Images --}}
            @if($product->images->isNotEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    @foreach($product->images as $img)
                        <img src="{{ asset('storage/' . $img->image) }}" alt="{{ $product->name }}" class="w-full h-32 object-cover rounded-md">
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Details --}}
            <div class="bg-white shadow-sm rounded-lg p-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div><dt class="text-sm text-gray-500">SKU</dt><dd class="text-sm font-medium text-gray-900">{{ $product->sku ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Category</dt><dd class="text-sm font-medium text-gray-900">{{ $product->category?->name ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Seller</dt><dd class="text-sm font-medium text-gray-900">{{ $product->seller?->name ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Status</dt><dd class="text-sm"><span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium @if($product->is_active) bg-green-100 text-green-800 @else bg-gray-100 text-gray-800 @endif">{{ $product->is_active ? 'Active' : 'Inactive' }}</span></dd></div>
                    <div><dt class="text-sm text-gray-500">Price</dt><dd class="text-sm font-medium text-gray-900">${{ number_format($product->price, 2) }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Discount Price</dt><dd class="text-sm font-medium text-red-600">{{ $product->discount_price ? '$' . number_format($product->discount_price, 2) : '—' }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Stock</dt><dd class="text-sm font-medium @if($product->stock > 0) text-green-600 @else text-red-600 @endif">{{ $product->stock }}</dd></div>
                    <div><dt class="text-sm text-gray-500">Created</dt><dd class="text-sm text-gray-900">{{ $product->created_at->format('M d, Y H:i') }}</dd></div>
                </dl>
                @if($product->description)
                <div class="mt-6 pt-4 border-t">
                    <h4 class="text-sm font-medium text-gray-500 mb-2">Description</h4>
                    <p class="text-sm text-gray-700 whitespace-pre-line">{{ $product->description }}</p>
                </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>