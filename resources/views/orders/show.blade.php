<x-layouts.app title="Sipariş {{ $order->external_order_no }} | {{ config('app.name', 'StokApp') }}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="m-0 text-2xl leading-tight font-semibold break-all md:text-3xl">Sipariş {{ $order->external_order_no }}</h1>
        <a href="{{ route('orders.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Siparişlere Dön</a>
    </div>

    @php
        $statusLabel = match ($order->status) {
            \App\Models\Order::STATUS_OPEN => 'Açık',
            \App\Models\Order::STATUS_PACKED => 'Paketlendi',
            \App\Models\Order::STATUS_CANCELLED => 'İptal edildi',
            default => $order->status,
        };
        $statusClass = match ($order->status) {
            \App\Models\Order::STATUS_PACKED => 'bg-green-100 text-green-800',
            \App\Models\Order::STATUS_CANCELLED => 'bg-red-100 text-red-800',
            default => 'bg-blue-100 text-blue-800',
        };
    @endphp

    <dl class="mb-6 grid gap-3 rounded-2xl border border-gray-200 bg-white p-4 text-base sm:grid-cols-2">
        <div>
            <dt class="font-semibold text-gray-600">Durum</dt>
            <dd class="m-0 mt-1">
                <span class="inline-flex min-h-11 items-center rounded-full px-3 text-base font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
            </dd>
        </div>
        <div>
            <dt class="font-semibold text-gray-600">Müşteri</dt>
            <dd class="m-0 mt-1 break-words">{{ $order->customer_name ?? '—' }}</dd>
        </div>
        <div>
            <dt class="font-semibold text-gray-600">Kargo firması</dt>
            <dd class="m-0 mt-1 break-words">{{ $order->cargo_company ?? '—' }}</dd>
        </div>
        <div>
            <dt class="font-semibold text-gray-600">Kargo takip no</dt>
            <dd class="m-0 mt-1 break-all">{{ $order->cargo_tracking_no ?? '—' }}</dd>
        </div>
    </dl>

    @if ($order->status === \App\Models\Order::STATUS_OPEN)
        <p class="mb-6">
            <a href="{{ route('orders.pack', $order) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800 sm:w-auto">Paketle</a>
        </p>

        <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mb-6">
            @csrf
            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-base font-bold text-red-800 hover:bg-red-100 focus-visible:outline-2 focus-visible:outline-red-600 sm:w-auto">Siparişi İptal Et</button>
        </form>
    @endif

    <h2 class="m-0 mb-3 text-lg leading-snug font-semibold">Satırlar</h2>

    @if ($order->orderLines->isEmpty())
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            Bu siparişin satırı yok.
        </p>
    @else
        {{-- Dar ekran: kart listesi. --}}
        <div class="grid gap-4 md:hidden">
            @foreach ($order->orderLines as $line)
                <article class="rounded-2xl border border-gray-200 bg-white p-4">
                    <h3 class="m-0 text-lg leading-snug font-semibold break-words">{{ $line->product?->name ?? 'Ürün silinmiş' }}</h3>
                    <dl class="mt-2 grid gap-1 text-base text-gray-600">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">SKU</dt>
                            <dd class="m-0 text-right break-all">{{ $line->product?->sku ?? '—' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Barkod</dt>
                            <dd class="m-0 text-right break-all">{{ $line->barcode ?? '—' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Adet</dt>
                            <dd class="m-0 text-right">{{ $line->qty }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Birim fiyat</dt>
                            <dd class="m-0 text-right">{{ $line->unit_price !== null ? number_format((float) $line->unit_price, 2, ',', '.').' ₺' : '—' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Okutulan adet</dt>
                            <dd class="m-0 text-right">{{ $line->scanned_qty }}</dd>
                        </div>
                    </dl>
                </article>
            @endforeach
        </div>

        {{-- Geniş ekran: tablo. --}}
        <div class="hidden overflow-x-auto rounded-2xl border border-gray-200 bg-white md:block">
            <table class="w-full border-collapse text-base">
                <thead>
                    <tr>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Ürün</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">SKU</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Barkod</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Adet</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Birim Fiyat</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Okutulan Adet</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->orderLines as $line)
                        <tr>
                            <th scope="row" class="border-b border-gray-200 px-4 py-3 font-semibold break-words">{{ $line->product?->name ?? 'Ürün silinmiş' }}</th>
                            <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $line->product?->sku ?? '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $line->barcode ?? '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $line->qty }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $line->unit_price !== null ? number_format((float) $line->unit_price, 2, ',', '.').' ₺' : '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $line->scanned_qty }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
