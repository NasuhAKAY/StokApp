<x-layouts.app title="Siparişler | {{ config('app.name', 'StokApp') }}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="m-0 text-2xl leading-tight font-semibold md:text-3xl">Siparişler</h1>
        <a href="{{ route('orders.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Yeni Sipariş</a>
    </div>

    @if ($orders->isEmpty())
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            Henüz sipariş yok.
        </p>
    @else
        {{-- Dar ekran: kart listesi. --}}
        <div class="grid gap-4 md:hidden">
            @foreach ($orders as $order)
                @php
                    $statusLabel = match ($order->status) {
                        \App\Models\Order::STATUS_OPEN => 'Açık',
                        \App\Models\Order::STATUS_PACKED => 'Paketlendi',
                        default => $order->status,
                    };
                    $statusClass = $order->status === \App\Models\Order::STATUS_PACKED
                        ? 'bg-green-100 text-green-800'
                        : 'bg-blue-100 text-blue-800';
                @endphp
                <article class="rounded-2xl border border-gray-200 bg-white p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="m-0 text-lg leading-snug font-semibold break-all">{{ $order->external_order_no }}</h2>
                        <span class="inline-flex min-h-11 items-center rounded-full px-3 text-base font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                    </div>
                    <dl class="mt-2 grid gap-1 text-base text-gray-600">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Müşteri</dt>
                            <dd class="m-0 text-right break-words">{{ $order->customer_name ?? '—' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Satır sayısı</dt>
                            <dd class="m-0 text-right">{{ $order->order_lines_count }}</dd>
                        </div>
                    </dl>
                    <div class="mt-4">
                        <a href="{{ route('orders.show', $order) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Detay</a>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Geniş ekran: tablo. --}}
        <div class="hidden overflow-x-auto rounded-2xl border border-gray-200 bg-white md:block">
            <table class="w-full border-collapse text-base">
                <thead>
                    <tr>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Sipariş No</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Müşteri</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Durum</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Satır Sayısı</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php
                            $statusLabel = match ($order->status) {
                                \App\Models\Order::STATUS_OPEN => 'Açık',
                                \App\Models\Order::STATUS_PACKED => 'Paketlendi',
                                default => $order->status,
                            };
                            $statusClass = $order->status === \App\Models\Order::STATUS_PACKED
                                ? 'bg-green-100 text-green-800'
                                : 'bg-blue-100 text-blue-800';
                        @endphp
                        <tr>
                            <th scope="row" class="border-b border-gray-200 px-4 py-3 font-semibold break-all">{{ $order->external_order_no }}</th>
                            <td class="border-b border-gray-200 px-4 py-3 break-words">{{ $order->customer_name ?? '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">
                                <span class="inline-flex min-h-11 items-center rounded-full px-3 text-base font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                            </td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $order->order_lines_count }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">
                                <a href="{{ route('orders.show', $order) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Detay</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($orders->hasPages())
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    @endif
</x-layouts.app>
