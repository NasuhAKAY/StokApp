<x-layouts.app title="Paketle | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 text-2xl leading-tight font-semibold md:text-3xl">Paketle</h1>
    <p class="mt-2 mb-5 text-base text-gray-600">Sipariş numarasını veya kargo takip numarasını okutun ya da yazın, Enter'a basın.</p>

    <form method="POST" action="{{ route('orders.pack.lookup') }}" class="rounded-2xl border border-gray-200 bg-white p-4">
        @csrf
        <label for="code" class="mb-2 block text-base font-semibold">Sipariş veya kargo takip numarası</label>
        <input id="code" name="code" type="text" inputmode="text" autocomplete="off" autofocus value="{{ old('code') }}"
               class="min-h-11 w-full rounded-xl border border-gray-300 px-4 py-3 text-base focus-visible:outline-2 focus-visible:outline-blue-600">
        @error('code')
            <p role="alert" class="m-0 mt-2 text-base text-red-700">{{ $message }}</p>
        @enderror
        <button type="submit" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800 sm:w-auto">Siparişi Aç</button>
    </form>

    <script>
        (function () {
            var input = document.getElementById('code');
            if (input) {
                input.focus();
            }
        })();
    </script>
</x-layouts.app>
