<?php

namespace App\Livewire\Orders;

use App\Models\Order;
use App\Services\PackScanService;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Component;

class Pack extends Component
{
    // Livewire ilk kez render'ı mount() ÖNCESİ yapar; bu yüzden order
    // model parametresi varsayılan değeri olmadan tipli bir özellik
    // "before initialization" hatası verir. Model yalnızca render (view)
    // içindir; barkod okutma ise mount() dışında da çalışabilmeli, bu
    // yüzden bileşen sadece integer order_id taşır.
    public $order_id;

    public string $barcode = '';

    public array $scanResult = [];

    public bool $complete = false;

    public bool $hasUnmatched = false;

    public bool $isOpen = false;

    public function mount(int $order_id)
    {
        $order = Order::query()->find($order_id);

        if ($order === null) {
            abort(404);
        }

        $this->order_id = $order_id;
        $this->refreshState();
        $this->scanResult = session('scan_result') ?? [];
    }

    public function scan(?string $barcode = null): void
    {
        $result = app(PackScanService::class)->scan(
            (int) $this->order_id,
            $barcode ?? $this->barcode,
        );

        $this->scanResult = $result;
        $this->barcode = '';

        session()->forget('scan_result');

        $this->refreshState();
    }

    public function close(): void
    {
        $error = null;

        DB::transaction(function () use (&$error): void {
            $lockedOrder = Order::query()
                ->whereKey((int) $this->order_id)
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null) {
                $error = 'Sipariş bulunamadı.';

                return;
            }

            if ($lockedOrder->status !== Order::STATUS_OPEN) {
                $error = 'Yalnızca açık sipariş paket kapatılabilir.';

                return;
            }

            $lines = $lockedOrder->orderLines()->get();

            if ($lines->isEmpty()) {
                $error = 'Satırı olmayan sipariş paket kapatılamaz.';

                return;
            }

            if ($lines->contains(fn ($line) => $line->product_id === null)) {
                $error = 'Eşleştirilmemiş ürünlü sipariş paket kapatılamaz; önce ürünleri eşleştirin.';

                return;
            }

            if ($lines->contains(fn ($line) => (int) $line->scanned_qty < (int) $line->qty)) {
                $error = 'Tüm adetler okutulmadan paket kapatılamaz.';

                return;
            }

            // Stok, sipariş kaydı sırasında düştü; kapatmada hareket yazılmaz.
            $lockedOrder->update(['status' => Order::STATUS_PACKED]);
        });

        $this->refreshState();

        if ($error !== null) {
            $this->scanResult = ['type' => 'error', 'message' => $error];
        }
    }

    public function render(): View
    {
        $order = Order::query()
            ->with('orderLines.product')
            ->find((int) $this->order_id);

        return view('livewire.orders.pack', [
            'order' => $order,
            'order_id' => (int) $this->order_id,
        ]);
    }

    private function refreshState(): void
    {
        $order = Order::query()
            ->with('orderLines.product')
            ->find((int) $this->order_id);

        if ($order === null) {
            $this->isOpen = false;
            $this->hasUnmatched = false;
            $this->complete = false;

            return;
        }

        $this->isOpen = $order->status === Order::STATUS_OPEN;
        $this->hasUnmatched = $order->orderLines->contains(fn ($line) => $line->product_id === null);
        $this->complete = $this->isOpen
            && ! $this->hasUnmatched
            && $order->orderLines->isNotEmpty()
            && $order->orderLines->every(fn ($line) => (int) $line->scanned_qty >= (int) $line->qty);
    }
}
