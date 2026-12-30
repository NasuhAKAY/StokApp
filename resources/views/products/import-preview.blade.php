<x-layouts.app title="Aktarım Önizlemesi | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 mb-5 text-2xl leading-tight font-semibold md:text-3xl">Aktarım Önizlemesi</h1>

    <p class="mb-5 text-base leading-6 text-gray-600">
        Dosya: <strong>{{ $preview['file_name'] }}</strong> —
        {{ $preview['valid_count'] }} geçerli, {{ $preview['error_count'] }} hatalı,
        {{ $preview['warning_count'] ?? 0 }} uyarılı satır.
        Yalnızca geçerli satırlar aktarılır; hatalı satırlar atlanır.
        Uyarılı satırlar aktarılabilir.
    </p>

    @if (($preview['warning_count'] ?? 0) > 0)
        <section aria-labelledby="uyarilar" class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4">
            <h2 id="uyarilar" class="m-0 mb-3 text-lg leading-snug font-semibold text-amber-900">Uyarılar ({{ $preview['warning_count'] }})</h2>
            <p class="m-0 mb-3 text-base leading-6 text-amber-900">Uyarılar aktarımı engellemez; uyarılı satırlar geçerli sayılır.</p>
            <ul class="m-0 grid list-none gap-2 p-0">
                @foreach ($preview['rows'] as $row)
                    @if ($row['valid'] && ($row['warnings'] ?? []) !== [])
                        <li class="rounded-xl bg-white px-4 py-3 text-base leading-6 text-amber-900">
                            <strong>Satır {{ $row['row'] }}:</strong>
                            {{ implode(' ', $row['warnings']) }}
                            <span class="block break-all text-amber-700">SKU: {{ $row['data']['sku'] !== '' ? $row['data']['sku'] : '—' }}, Ürün adı: {{ $row['data']['name'] !== '' ? $row['data']['name'] : '—' }}</span>
                        </li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endif

    @if ($preview['error_count'] > 0)
        <section aria-labelledby="hatali-satirlar" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4">
            <h2 id="hatali-satirlar" class="m-0 mb-3 text-lg leading-snug font-semibold text-red-900">Hatalı satırlar ({{ $preview['error_count'] }})</h2>
            <ul class="m-0 grid list-none gap-2 p-0">
                @foreach ($preview['rows'] as $row)
                    @if (! $row['valid'])
                        <li class="rounded-xl bg-white px-4 py-3 text-base leading-6 text-red-800">
                            <strong>Satır {{ $row['row'] }}:</strong>
                            {{ implode(' ', $row['errors']) }}
                            <span class="block break-all text-red-600">SKU: {{ $row['data']['sku'] !== '' ? $row['data']['sku'] : '—' }}, Ürün adı: {{ $row['data']['name'] !== '' ? $row['data']['name'] : '—' }}</span>
                        </li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endif

    @if ($preview['valid_count'] > 0)
        <section aria-labelledby="gecerli-satirlar" class="mb-6">
            <h2 id="gecerli-satirlar" class="m-0 mb-3 text-lg leading-snug font-semibold">Geçerli satırlar ({{ $preview['valid_count'] }})</h2>

            {{-- Dar ekran: kart listesi. --}}
            <div class="grid gap-4 md:hidden">
                @foreach ($preview['rows'] as $row)
                    @if ($row['valid'])
                        <article class="rounded-2xl border border-gray-200 bg-white p-4">
                            <h3 class="m-0 text-lg leading-snug font-semibold break-words">{{ $row['data']['name'] }}</h3>
                            <dl class="mt-2 grid gap-1 text-base text-gray-600">
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="font-semibold text-gray-900">Satır</dt>
                                    <dd class="m-0">{{ $row['row'] }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="font-semibold text-gray-900">SKU</dt>
                                    <dd class="m-0 break-all">{{ $row['data']['sku'] }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="font-semibold text-gray-900">Barkod</dt>
                                    <dd class="m-0 break-all">{{ $row['data']['barcode'] ?? '—' }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="font-semibold text-gray-900">Satış fiyatı</dt>
                                    <dd class="m-0">{{ number_format((float) $row['data']['sale_price'], 2, ',', '.') }} ₺</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="font-semibold text-gray-900">Açılış stoğu</dt>
                                    <dd class="m-0">{{ $row['data']['opening_stock'] }}</dd>
                                </div>
                            </dl>
                            @if (($row['warnings'] ?? []) !== [])
                                <p class="mt-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-base leading-6 text-amber-900">
                                    <strong>Uyarı:</strong> {{ implode(' ', $row['warnings']) }}
                                </p>
                            @endif
                        </article>
                    @endif
                @endforeach
            </div>

            {{-- Geniş ekran: tablo. --}}
            <div class="hidden overflow-x-auto rounded-2xl border border-gray-200 bg-white md:block">
                <table class="w-full border-collapse text-base">
                    <thead>
                        <tr>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Satır</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Ürün</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">SKU</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Barkod</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Satış Fiyatı</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Açılış Stoğu</th>
                            <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Uyarı</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($preview['rows'] as $row)
                            @if ($row['valid'])
                                <tr>
                                    <td class="border-b border-gray-200 px-4 py-3">{{ $row['row'] }}</td>
                                    <th scope="row" class="border-b border-gray-200 px-4 py-3 font-semibold break-words">{{ $row['data']['name'] }}</th>
                                    <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $row['data']['sku'] }}</td>
                                    <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $row['data']['barcode'] ?? '—' }}</td>
                                    <td class="border-b border-gray-200 px-4 py-3">{{ number_format((float) $row['data']['sale_price'], 2, ',', '.') }} ₺</td>
                                    <td class="border-b border-gray-200 px-4 py-3">{{ $row['data']['opening_stock'] }}</td>
                                    <td class="border-b border-gray-200 px-4 py-3">
                                        @if (($row['warnings'] ?? []) !== [])
                                            <span class="text-amber-800">{{ implode(' ', $row['warnings']) }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <form method="post" action="{{ route('products.import.preview.confirm', $token) }}" class="flex flex-wrap gap-3">
            @csrf
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">
                {{ $preview['valid_count'] }} Ürünü Aktar
            </button>
            <a href="{{ route('products.import.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Vazgeç</a>
        </form>
    @else
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            Aktarılacak geçerli satır yok. Hatalı satırları düzeltip dosyayı yeniden yükleyin.
        </p>
        <a href="{{ route('products.import.index') }}" class="mt-4 inline-flex min-h-11 items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Dosyayı Yeniden Yükle</a>
    @endif
</x-layouts.app>
