<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PackScanService
{
    /**
     * Barkod okutma sipariş id'si ile yapılıyor: Livewire bileşeni mount()
     * dışında çağrıldığında bileşenin model parametresi güncellenmez,
     * ancak integer id (snapshot verisi olarak) her render'da korunur.
     */
    public function scan(int $orderId, string $barcode): array
    {
        $validated = Validator::make(['barcode' => $barcode], [
            'barcode' => ['required', 'string', 'max:255'],
        ])->validate();

        $barcode = trim((string) $validated['barcode']);

        $result = ['type' => 'error', 'message' => 'Barkod okunamadı.'];

        DB::transaction(function () use ($orderId, $barcode, &$result): void {
            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null) {
                $result = ['type' => 'error', 'message' => 'Sipariş bulunamadı.'];

                return;
            }

            if ($lockedOrder->status !== Order::STATUS_OPEN) {
                $result = ['type' => 'error', 'message' => 'Yalnızca açık siparişe barkod okutulabilir.'];

                return;
            }

            // Aynı barkodlu birden çok satır olabilir: ilk henüz tam
            // okutulmamış satırı seç; hepsi doluysa aşağıdaki fazlalık
            // denetimi tetiklenir.
            $line = $lockedOrder->orderLines()
                ->whereNotNull('barcode')
                ->where('barcode', $barcode)
                ->whereColumn('scanned_qty', '<', 'qty')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($line === null && $lockedOrder->orderLines()
                ->whereNotNull('barcode')
                ->where('barcode', $barcode)
                ->lockForUpdate()
                ->exists()) {
                $result = ['type' => 'error', 'message' => 'Fazla okutma: '.$barcode.' zaten tam okutuldu.'];

                return;
            }

            if ($line === null) {
                $result = ['type' => 'error', 'message' => 'Bu barkod siparişte yok: '.$barcode];

                return;
            }

            if ((int) $line->scanned_qty >= (int) $line->qty) {
                $result = ['type' => 'error', 'message' => 'Fazla okutma: '.$barcode.' zaten tam okutuldu.'];

                return;
            }

            $line->increment('scanned_qty');

            $result = ['type' => 'ok', 'message' => 'Doğru: '.$barcode.' ('.$line->scanned_qty.'/'.$line->qty.')'];
        });

        return $result;
    }
}
