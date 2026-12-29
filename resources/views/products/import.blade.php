<x-layouts.app title="Excel'den Aktar | {{ config('app.name', 'StokApp') }}">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="m-0 text-2xl leading-tight font-semibold md:text-3xl">Excel'den Ürün Aktar</h1>
        <a href="{{ route('products.import.template') }}"
           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Şablonu İndir</a>
    </div>

    <p class="mb-5 text-base leading-6 text-gray-600">
        Sütunlar: <strong>sku</strong> (zorunlu), <strong>barcode</strong> (metin olarak okunur, baştaki sıfırlar korunur),
        <strong>name</strong> (zorunlu), <strong>sale_price</strong> (zorunlu), <strong>opening_stock</strong> (isteğe bağlı),
        <strong>image_url</strong> (isteğe bağlı). Dosya önce önizlenir; onaylamadan hiçbir kayıt eklenmez.
    </p>

    <form method="post" action="{{ route('products.import.preview') }}" enctype="multipart/form-data" class="grid gap-5">
        @csrf
        @error('file')
            <p role="alert" class="m-0 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $message }}</p>
        @enderror

        <div class="grid gap-2">
            <label for="file" class="text-base leading-6 font-semibold">Excel dosyası</label>
            <input id="file" name="file" type="file" accept=".xlsx,.xls,.csv" required
                   class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base leading-6 text-gray-900 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800">Önizlemeyi Gör</button>
            <a href="{{ route('products.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-bold text-gray-900 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-blue-600">Vazgeç</a>
        </div>
    </form>
</x-layouts.app>
