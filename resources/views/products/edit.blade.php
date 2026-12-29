<x-layouts.app title="Ürünü Düzenle | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 mb-5 text-2xl leading-tight font-semibold md:text-3xl">Ürünü Düzenle</h1>

    <form method="post" action="{{ route('products.update', $product) }}" class="grid gap-5">
        @csrf
        @method('PUT')
        @include('products._form')
    </form>
</x-layouts.app>
