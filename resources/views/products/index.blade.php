<x-layouts.app title="Ürünler | {{ config('app.name', 'StokApp') }}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="m-0 text-2xl leading-tight font-semibold md:text-3xl">Ürünler</h1>
        <a href="{{ route('products.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Yeni Ürün</a>
    </div>

    <livewire:products.index />
</x-layouts.app>
