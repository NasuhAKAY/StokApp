<div>
    @php
        $isOpen = $this->isOpen;
        $hasUnmatched = $this->hasUnmatched;
        $complete = $this->complete;
        $scanResult = $this->scanResult;
        $orderStatus = $order?->status;
        $orderLines = $order?->orderLines ?? [];
    @endphp

    @if (is_array($scanResult) && isset($scanResult['type'], $scanResult['message']))
        <p role="{{ $scanResult['type'] === 'ok' ? 'status' : 'alert' }}" data-scan-result="{{ $scanResult['type'] }}"
           class="mb-4 rounded-xl border px-4 py-3 text-base leading-6 {{ $scanResult['type'] === 'ok' ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800' }}">{{ $scanResult['message'] }}</p>
    @endif

    @if ($errors->has('barcode'))
        <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-base leading-6 text-red-800">{{ $errors->first('barcode') }}</p>
    @endif

    @if ($hasUnmatched)
        <p role="alert" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-base leading-6 text-amber-800">Bu siparişte eşleştirilmemiş ürün var; ürünler eşleştirilmeden paket kapatılamaz.</p>
    @endif

    @if (! $isOpen)
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            Bu sipariş {{ $orderStatus === \App\Models\Order::STATUS_PACKED ? 'paketlendi' : 'iptal edildi' }}; barkod okutulamaz.
        </p>
    @else
        <form wire:submit="scan" class="mb-6 rounded-2xl border border-gray-200 bg-white p-4">
            @csrf
            <label for="barcode" class="mb-2 block text-base font-semibold">Barkod okut (USB okuyucu veya elle yaz, Enter'a bas)</label>
            <input id="barcode" name="barcode" type="text" inputmode="numeric" autocomplete="off" autofocus
                   wire:model="barcode" placeholder="Barkod girin"
                   class="min-h-11 w-full rounded-xl border border-gray-300 px-4 py-3 text-base focus-visible:outline-2 focus-visible:outline-blue-600">
            <p class="m-0 mt-2 text-base text-gray-600">Doğru barkod yeşil, yanlış veya fazla barkod kırmızı gösterir ve ses çıkarır.</p>
        </form>
    @endif

    <h2 class="m-0 mb-3 text-lg leading-snug font-semibold">Satırlar</h2>

    @if (count($orderLines) === 0)
        <p class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-base text-gray-600">
            Bu siparişin satırı yok.
        </p>
    @else
        <div class="grid gap-4 md:hidden">
            @foreach ($orderLines as $line)
                <article class="rounded-2xl border p-4 {{ (int) $line->scanned_qty === (int) $line->qty ? 'border-green-200 bg-green-50' : 'border-gray-200 bg-white' }}">
                    <h3 class="m-0 text-lg leading-snug font-semibold break-words">{{ $line->product?->name ?? 'Ürün silinmiş' }}</h3>
                    <dl class="mt-2 grid gap-1 text-base text-gray-600">
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Barkod</dt>
                            <dd class="m-0 text-right break-all">{{ $line->barcode ?? 'Barkodsuz' }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4">
                            <dt class="font-semibold text-gray-900">Okutulan</dt>
                            <dd class="m-0 text-right">{{ $line->scanned_qty }} / {{ $line->qty }}</dd>
                        </div>
                    </dl>
                </article>
            @endforeach
        </div>

        <div class="hidden overflow-x-auto rounded-2xl border border-gray-200 bg-white md:block">
            <table class="w-full border-collapse text-base">
                <thead>
                    <tr>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Ürün</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Barkod</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Adet</th>
                        <th scope="col" class="border-b border-gray-200 bg-gray-50 px-4 py-3 text-left">Okutulan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orderLines as $line)
                        <tr class="{{ (int) $line->scanned_qty === (int) $line->qty ? 'bg-green-50' : '' }}">
                            <th scope="row" class="border-b border-gray-200 px-4 py-3 font-semibold break-words">{{ $line->product?->name ?? 'Ürün silinmiş' }}</th>
                            <td class="border-b border-gray-200 px-4 py-3 break-all">{{ $line->barcode ?? 'Barkodsuz' }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $line->qty }}</td>
                            <td class="border-b border-gray-200 px-4 py-3">{{ $line->scanned_qty }} / {{ $line->qty }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($isOpen)
        <form wire:submit="close" class="mt-6">
            @csrf
            <button type="submit" @disabled(! $complete) class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-blue-600 px-4 py-3 text-base font-bold text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-blue-800 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">Paketi Kapat</button>
            @if (! $complete)
                <p class="m-0 mt-2 text-base text-gray-600">Paketi kapatmak için tüm adetleri okutun.</p>
            @endif
        </form>
    @endif

    <script>
        (function () {
            var input = document.getElementById('barcode');
            if (input) {
                input.focus({ preventScroll: true });
            }

            var banner = document.querySelector('[data-scan-result]');
            if (!banner) {
                return;
            }
            try {
                var audio = new (window.AudioContext || window.webkitAudioContext)();
                var oscillator = audio.createOscillator();
                var gain = audio.createGain();
                oscillator.frequency.value = banner.dataset.scanResult === 'ok' ? 880 : 220;
                gain.gain.value = 0.1;
                oscillator.connect(gain);
                gain.connect(audio.destination);
                oscillator.start();
                oscillator.stop(audio.currentTime + 0.15);
            } catch (error) {
                // Ses desteklenmiyorsa görsel uyarı yeterli.
            }
        })();
    </script>
</div>