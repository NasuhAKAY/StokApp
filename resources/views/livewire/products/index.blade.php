<div>
    <div class="mb-4 grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
        <input wire:model.live="search" type="search" inputmode="search" autocomplete="off"
               placeholder="Ad, SKU veya barkod ile arayın" aria-label="Ürün ara"
               class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
        <div class="flex flex-wrap gap-3">
            @if ($search !== '')
                <button type="button" wire:click="$set('search', '')"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">
                    Temizle
                </button>
            @endif
        </div>
    </div>

    @if ($products->isEmpty())
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            @if ($search !== '')
                “{{ $search }}” için ürün bulunamadı.
            @else
                Henüz ürün yok.
            @endif
        </p>
    @else
        {{-- Dar ekran: kart listesi. --}}
        <div class="products-cards grid gap-4 md:hidden" aria-live="polite">
            @foreach ($products as $product)
                <article class="product-card rounded-2xl border border-gray-200 bg-white p-4" data-product-id="{{ $product->id }}">
                    <h2 class="text-lg leading-snug font-semibold break-words">{{ $product->name }}</h2>
                    <dl class="mt-2 grid gap-1 text-base text-gray-600">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">SKU</dt>
                            <dd class="m-0 text-right break-all">{{ $product->sku }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Barkod</dt>
                            <dd class="m-0 text-right break-all">{{ $product->barcode ?? '—' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Satış fiyatı</dt>
                            <dd class="m-0 text-right">{{ $product->sale_price !== null ? number_format((float) $product->sale_price, 2, ',', '.').' ₺' : '—' }}</dd>
                        </div>
                    </dl>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('products.edit', $product) }}"
                           class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Düzenle</a>
                        <form method="post" action="{{ route('products.destroy', $product) }}" class="m-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit" onclick="return confirm('Bu ürünü silmek istiyor musunuz?')"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-red-600 px-4 py-2 text-base font-bold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-red-800">Sil</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Geniş ekran: tablo. --}}
        <div class="products-table-wrap hidden overflow-x-auto rounded-2xl border border-gray-200 bg-white md:block">
            <table class="products-table w-full border-collapse text-base">
                <thead>
                    <tr>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Ürün</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">SKU</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Barkod</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Satış Fiyatı</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <th scope="row" class="border-b border-gray-200 px-4 py-3 font-semibold break-words">{{ $product->name }}</th>
                            <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $product->sku }}</td>
                            <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $product->barcode ?? '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $product->sale_price !== null ? number_format((float) $product->sale_price, 2, ',', '.').' ₺' : '—' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">
                                <div class="flex flex-wrap gap-3">
                                    <a href="{{ route('products.edit', $product) }}"
                                       class="inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Düzenle</a>
                                    <form method="post" action="{{ route('products.destroy', $product) }}" class="m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" onclick="return confirm('Bu ürünü silmek istiyor musunuz?')"
                                                class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-red-600 px-4 py-2 text-base font-bold text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-red-800">Sil</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($products->hasPages())
            <nav aria-label="Sayfalandırma" class="mt-4 flex flex-wrap items-center gap-2">
                @if ($products->onFirstPage())
                    <span class="inline-flex min-h-11 min-w-11 cursor-default items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-semibold text-gray-400">« Önceki</span>
                @else
                    <button type="button" wire:click="previousPage" class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-semibold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">« Önceki</button>
                @endif

                @foreach ($products->getUrlRange(1, $products->lastPage()) as $page => $url)
                    @if ($page === $products->currentPage())
                        <span class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-blue-600 bg-blue-600 px-3 py-2 text-base font-semibold text-white">{{ $page }}</span>
                    @else
                        <button type="button" wire:click="gotoPage({{ $page }})" class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-semibold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">{{ $page }}</button>
                    @endif
                @endforeach

                @if ($products->hasMorePages())
                    <button type="button" wire:click="nextPage" class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-semibold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Sonraki »</button>
                @else
                    <span class="inline-flex min-h-11 min-w-11 cursor-default items-center justify-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-semibold text-gray-400">Sonraki »</span>
                @endif
            </nav>
        @endif
    @endif
</div>
