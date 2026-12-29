<x-layouts.app>
    <h1 class="m-0 text-2xl leading-tight font-semibold md:text-3xl">{{ config('app.name', 'StokApp') }}</h1>
    <p class="mt-2 mb-5 text-base text-gray-600">Tek mağazalık stok, sipariş ve paketleme uygulaması.</p>

    @if (auth()->check())
        <p class="mb-5 text-base">{{ auth()->user()->name }} olarak giriş yaptınız.</p>
    @endif

    <p class="m-0">
        <a href="{{ route('products.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Ürünleri Görüntüle</a>
    </p>
</x-layouts.app>
