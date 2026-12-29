<x-layouts.app title="Ürünü Düzenle | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 mb-5 text-2xl leading-tight font-semibold md:text-3xl">Ürünü Düzenle</h1>

    <form method="post" action="{{ route('products.update', $product) }}" class="grid gap-5">
        @csrf
        @method('PUT')
        @include('products._form')
    </form>

    <section aria-labelledby="stock-heading" class="mt-8 grid gap-5">
        <h2 id="stock-heading" class="m-0 text-xl leading-tight font-semibold md:text-2xl">Stok</h2>

        <p class="m-0 rounded-xl border border-gray-200 bg-white px-4 py-3 text-base leading-6">
            Mevcut stok: <strong>{{ $stock }}</strong>
            <span class="text-gray-600">(tüm stok hareketlerinin toplamı)</span>
        </p>

        <form method="post" action="{{ route('products.stock-adjustments.store', $product) }}" class="grid gap-5 rounded-2xl border border-gray-200 bg-white p-4 md:p-5">
            @csrf
            {{-- Çift tıklamada aynı anahtar tekrar gelir; StockService ikinci kaydı oluşturmaz. --}}
            <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">

            @if ($errors->stock->any())
                <p role="alert" class="m-0 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $errors->stock->first() }}</p>
            @endif

            <div class="grid gap-2">
                <label for="stock_type" class="text-base leading-6 font-semibold">İşlem</label>
                <select id="stock_type" name="type" required
                        class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                    <option value="stock_in" @selected(old('type') === 'stock_in')>Stok girişi</option>
                    <option value="stock_out" @selected(old('type') === 'stock_out')>Stok çıkışı</option>
                </select>
            </div>

            <div class="grid gap-2">
                <label for="stock_quantity" class="text-base leading-6 font-semibold">Miktar *</label>
                <input id="stock_quantity" name="quantity" type="number" inputmode="numeric" min="1" step="1" value="{{ old('quantity') }}" required
                       class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            </div>

            <div>
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Kaydet</button>
            </div>
        </form>

        <h3 class="m-0 text-lg leading-tight font-semibold">Hareket Geçmişi</h3>

        @if ($movements->isEmpty())
            <p class="m-0 rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">Henüz stok hareketi yok.</p>
        @else
            {{-- Dar ekran: kart görünümü. --}}
            <div class="grid gap-4 md:hidden" aria-live="polite">
                @foreach ($movements as $movement)
                    <article class="rounded-2xl border border-gray-200 bg-white p-4">
                        <p class="m-0 text-base leading-6 font-semibold">{{ $movement->created_at?->format('d.m.Y H:i') ?? '—' }}</p>
                        <dl class="mt-2 grid gap-1 text-base text-gray-600">
                            <div class="flex items-baseline justify-between gap-4">
                                <dt class="font-semibold text-gray-900">Tür</dt>
                                <dd class="m-0 text-right">{{ $movement->reason === 'stock_in' ? 'Giriş' : 'Çıkış' }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4">
                                <dt class="font-semibold text-gray-900">Miktar</dt>
                                <dd class="m-0 text-right font-semibold {{ $movement->qty > 0 ? 'text-green-700' : 'text-red-700' }}">{{ $movement->qty > 0 ? '+' : '' }}{{ $movement->qty }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4">
                                <dt class="font-semibold text-gray-900">Referans</dt>
                                <dd class="m-0 text-right break-all">{{ $movement->ref_type }} / {{ $movement->ref_id }}</dd>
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
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Tarih</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Tür</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Miktar</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Referans</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr>
                                <td class="border-b border-gray-200 px-4 py-3">{{ $movement->created_at?->format('d.m.Y H:i') ?? '—' }}</td>
                                <td class="border-b border-gray-200 px-4 py-3">{{ $movement->reason === 'stock_in' ? 'Giriş' : 'Çıkış' }}</td>
                                <td class="border-b border-gray-200 px-4 py-3 font-semibold {{ $movement->qty > 0 ? 'text-green-700' : 'text-red-700' }}">{{ $movement->qty > 0 ? '+' : '' }}{{ $movement->qty }}</td>
                                <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $movement->ref_type }} / {{ $movement->ref_id }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
