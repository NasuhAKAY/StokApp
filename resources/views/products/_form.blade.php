@if ($errors->any())
    <p role="alert" class="m-0 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $errors->first() }}</p>
@endif

<div class="grid gap-2">
    <label for="name" class="text-base leading-6 font-semibold">Ürün adı *</label>
    <input id="name" name="name" type="text" value="{{ old('name', $product->name) }}" autocomplete="off" required
           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
</div>

<div class="grid gap-2">
    <label for="sku" class="text-base leading-6 font-semibold">SKU *</label>
    <input id="sku" name="sku" type="text" value="{{ old('sku', $product->sku) }}" autocomplete="off" required
           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
</div>

<div class="grid gap-2">
    <label for="barcode" class="text-base leading-6 font-semibold">Barkod</label>
    <input id="barcode" name="barcode" type="text" inputmode="numeric" autocomplete="off" value="{{ old('barcode', $product->barcode) }}"
           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
    <p class="m-0 text-base leading-6 text-gray-500">Barkod metin olarak saklanır; baştaki sıfırlar korunur.</p>
</div>

<div class="grid gap-2">
    <label for="sale_price" class="text-base leading-6 font-semibold">Satış fiyatı (₺) *</label>
    <input id="sale_price" name="sale_price" type="number" inputmode="decimal" step="0.01" min="0" value="{{ old('sale_price', $product->sale_price) }}" required
           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
</div>

<div class="grid gap-2">
    <label for="image_url" class="text-base leading-6 font-semibold">Görsel adresi (URL)</label>
    <input id="image_url" name="image_url" type="url" inputmode="url" autocomplete="off" value="{{ old('image_url', $product->image_url) }}"
           class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
</div>

<div class="flex flex-wrap gap-3">
    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">{{ $product->exists ? 'Kaydet' : 'Ürünü Ekle' }}</button>
    <a href="{{ route('products.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Vazgeç</a>
</div>
