<x-layouts.app title="Yeni Sipariş | {{ config('app.name', 'StokApp') }}">
    <h1 class="m-0 mb-5 text-2xl leading-tight font-semibold md:text-3xl">Yeni Sipariş</h1>

    @if ($errors->any())
        <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $errors->first() }}</p>
    @endif

    @if ($products->isEmpty())
        <p role="alert" class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-base leading-6 text-amber-900">
            Sipariş oluşturmak için önce ürün ekleyin.
        </p>
    @endif

    @php
        $oldLines = old('lines', [null]);
        if (! is_array($oldLines) || $oldLines === []) {
            $oldLines = [null];
        }
    @endphp

    <form method="post" action="{{ route('orders.store') }}" class="grid gap-5">
        @csrf

        <div class="grid gap-2">
            <label for="external_order_no" class="text-base leading-6 font-semibold">Sipariş numarası *</label>
            <input id="external_order_no" name="external_order_no" type="text" value="{{ old('external_order_no') }}" autocomplete="off" required
                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            @error('external_order_no')
                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="customer_name" class="text-base leading-6 font-semibold">Müşteri adı</label>
            <input id="customer_name" name="customer_name" type="text" value="{{ old('customer_name') }}" autocomplete="off"
                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            @error('customer_name')
                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="cargo_company" class="text-base leading-6 font-semibold">Kargo firması</label>
            <input id="cargo_company" name="cargo_company" type="text" value="{{ old('cargo_company') }}" autocomplete="off"
                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            @error('cargo_company')
                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="cargo_tracking_no" class="text-base leading-6 font-semibold">Kargo takip no</label>
            <input id="cargo_tracking_no" name="cargo_tracking_no" type="text" value="{{ old('cargo_tracking_no') }}" autocomplete="off"
                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            @error('cargo_tracking_no')
                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
            @enderror
        </div>

        <fieldset class="m-0 min-w-0 rounded-2xl border border-gray-200 bg-white p-4">
            <legend class="px-2 text-base leading-6 font-semibold">Ürün satırları *</legend>

            <div id="order-lines" class="grid gap-4">
                @foreach ($oldLines as $index => $line)
                    <div class="order-line grid gap-3 md:grid-cols-[1fr_8rem_10rem_minmax(3rem,auto)] md:items-end">
                        <div class="grid gap-2">
                            <label for="lines-{{ $index }}-product_id" class="text-base leading-6 font-semibold">Ürün *</label>
                            <select id="lines-{{ $index }}-product_id" name="lines[{{ $index }}][product_id]" aria-label="Ürün" required
                                    class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                                <option value="">Ürün seçin</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}" @selected((string) ($line['product_id'] ?? '') === (string) $product->id)>
                                        {{ $product->sku }} — {{ $product->name }}{{ $product->barcode ? ' (Barkod: '.$product->barcode.')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('lines.'.$index.'.product_id')
                                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-2">
                            <label for="lines-{{ $index }}-qty" class="text-base leading-6 font-semibold">Adet *</label>
                            <input id="lines-{{ $index }}-qty" name="lines[{{ $index }}][qty]" type="number" inputmode="numeric" min="1" max="1000000" value="{{ $line['qty'] ?? 1 }}" required
                                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                            @error('lines.'.$index.'.qty')
                                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-2">
                            <label for="lines-{{ $index }}-unit_price" class="text-base leading-6 font-semibold">Birim fiyat (₺)</label>
                            <input id="lines-{{ $index }}-unit_price" name="lines[{{ $index }}][unit_price]" type="number" inputmode="decimal" step="0.01" min="0" max="99999999.99" value="{{ $line['unit_price'] ?? '' }}" placeholder="Boşsa satış fiyatı"
                                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
                            @error('lines.'.$index.'.unit_price')
                                <p role="alert" class="m-0 text-base leading-6 text-red-800">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="button" class="remove-line inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-xl border border-red-300 bg-white px-4 py-3 text-base font-bold text-red-800 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-600" aria-label="Satırı kaldır">Sil</button>
                    </div>
                @endforeach
            </div>

            @error('lines')
                <p role="alert" class="mt-3 text-base leading-6 text-red-800">{{ $message }}</p>
            @enderror

            <div class="mt-4">
                <button type="button" id="add-line" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Satır ekle</button>
            </div>
        </fieldset>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Siparişi Oluştur</button>
            <a href="{{ route('orders.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Vazgeç</a>
        </div>
    </form>

    <script>
        (function () {
            var container = document.getElementById('order-lines');
            var addButton = document.getElementById('add-line');
            if (!container || !addButton) {
                return;
            }

            // Satır sayısı değil, DOM'daki mevcut lines[<n>] indekslerinin
            // en büyüğü + 1: silme sonrası old('lines') seyrek anahtarlarla
            // (örn. 0 ve 2) render edilirse klon mevcut indeksi tekrarlamasın.
            // Her eklemede mevcut DOM'dan yeniden hesapla; silme sonrası
            // seyrek indekslerde mevcut bir indeksi tekrarlamaz.
            function nextLineIndex() {
                var maxIndex = -1;
                container.querySelectorAll('[name]').forEach(function (element) {
                    var match = /^lines\[(\d+)\]/.exec(element.name || '');
                    if (match) {
                        maxIndex = Math.max(maxIndex, parseInt(match[1], 10));
                    }
                });

                return maxIndex + 1;
            }

            addButton.addEventListener('click', function () {
                var first = container.querySelector('.order-line');
                if (!first) {
                    return;
                }

                var index = nextLineIndex();
                var clone = first.cloneNode(true);

                // Klonlanan satırda hata mesajları taşınmasın.
                // Mevcut işaret: hata paragrafları role="alert" + text-red-800
                // (yalnızca <p>: "Sil" butonu da text-red-800 taşıyor).
                clone.querySelectorAll('p[role="alert"], p.text-red-800').forEach(function (element) {
                    element.remove();
                });
                clone.querySelectorAll('input').forEach(function (input) {
                    input.value = input.name.indexOf('[qty]') !== -1 ? '1' : '';
                });
                clone.querySelectorAll('select').forEach(function (select) {
                    select.value = '';
                });
                clone.querySelectorAll('[id]').forEach(function (element) {
                    element.id = element.id.replace(/lines-\d+/, 'lines-' + index);
                });
                clone.querySelectorAll('label[for]').forEach(function (element) {
                    element.setAttribute('for', element.getAttribute('for').replace(/lines-\d+/, 'lines-' + index));
                });
                clone.querySelectorAll('[name]').forEach(function (element) {
                    element.name = element.name.replace(/lines\[\d+\]/, 'lines[' + index + ']');
                });

                container.appendChild(clone);
            });

            container.addEventListener('click', function (event) {
                var button = event.target.closest('.remove-line');
                if (!button) {
                    return;
                }
                if (container.querySelectorAll('.order-line').length <= 1) {
                    return;
                }
                button.closest('.order-line').remove();
            });
        })();
    </script>
</x-layouts.app>
