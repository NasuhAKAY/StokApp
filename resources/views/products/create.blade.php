<x-layouts.app title="Ürün Ekle | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 mb-5 text-2xl leading-tight font-semibold md:text-3xl">Ürün Ekle</h1>

    <form method="post" action="{{ route('products.store') }}" class="grid gap-5">
        @csrf
        @include('products._form')
    </form>
</x-layouts.app>
