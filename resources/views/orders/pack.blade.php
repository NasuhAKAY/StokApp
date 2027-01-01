<x-layouts.app title="Paketle {{ $order->id > 0 ? $order->external_order_no : 'Sipariş' }} | {{ config('app.name', 'StokApp') }}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="m-0 text-2xl leading-tight font-semibold break-all md:text-3xl">Paketle {{ $order->id > 0 ? $order->external_order_no : 'Sipariş' }}</h1>
        <a href="{{ route('orders.show', $order->id > 0 ? $order : collect()) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Siparişe Dön</a>
    </div>

    @if ($order->id <= 0)
        <div class="mb-4 rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">Sipariş bulunamadı.</div>
    @endif

    {{-- Odak/ses betiği yalnızca Livewire görünümünde; burada
         yinelenmemesi gerekir (her render'da tekrar çalışır). --}}
    <livewire:orders.pack :order_id="$order->id" />
</x-layouts.app>