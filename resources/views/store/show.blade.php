<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $product->name }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 p-6">
                    <!-- Images -->
                    <div>
                        <div class="aspect-square bg-gray-100 rounded-lg overflow-hidden">
                            @if($product->images->isNotEmpty())
                                <img id="main-image" src="{{ $product->images->first()->url }}" alt="{{ $product->name }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-gray-400">
                                    <svg class="h-32 w-32" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                </div>
                            @endif
                        </div>
                        @if($product->images->count() > 1)
                            <div class="flex gap-2 mt-3 overflow-x-auto">
                                @foreach($product->images as $image)
                                    <button onclick="document.getElementById('main-image').src='{{ $image->url }}'" class="w-16 h-16 rounded-md overflow-hidden border-2 {{ $loop->first ? 'border-indigo-500' : 'border-transparent hover:border-gray-300' }}">
                                        <img src="{{ $image->url }}" alt="" class="w-full h-full object-cover">
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <!-- Details -->
                    <div class="flex flex-col">
                        <h1 class="text-2xl font-bold text-gray-900">{{ $product->name }}</h1>
                        @if($product->brand)
                            <p class="text-sm text-gray-500 mt-1">Brand: {{ $product->brand->name }}</p>
                        @endif
                        @if($product->category)
                            <p class="text-sm text-gray-500 mt-1">Category: {{ $product->category->name }}</p>
                        @endif
                        <p class="text-3xl font-bold text-indigo-600 mt-4">${{ number_format($product->price, 2) }}</p>
                        @if($product->description)
                            <div class="mt-4 text-gray-600 text-sm leading-relaxed">{{ $product->description }}</div>
                        @endif
                        <!-- Add to Cart -->
                        <form method="POST" action="{{ route('cart.store') }}" class="mt-6 flex items-center gap-3">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <input type="number" name="quantity" value="1" min="1" max="{{ $product->stock }}"
                                   class="w-20 border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm px-3 py-2">
                            <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-2 px-6 rounded-md transition duration-150 ease-in-out">
                                Add to Cart
                            </button>
                        </form>
                        @if(session('success'))
                            <p class="mt-3 text-sm text-green-600">{{ session('success') }}</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Related Products -->
            @if(isset($relatedProducts) && $relatedProducts->isNotEmpty())
                <div class="mt-8">
                    <h2 class="text-lg font-semibold text-gray-800 mb-4">Related Products</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                        @foreach($relatedProducts as $related)
                            <a href="{{ route('store.show', $related->slug) }}"
                               class="block bg-white shadow-sm rounded-lg overflow-hidden border border-gray-100 hover:shadow-md transition duration-200 ease-in-out">
                                <div class="p-4">
                                    <div class="text-sm font-medium text-gray-900 truncate">{{ $related->name }}</div>
                                    <div class="text-indigo-600 font-semibold mt-1">${{ number_format($related->price, 2) }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>