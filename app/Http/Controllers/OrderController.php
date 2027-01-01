<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Services\PackScanService;
use App\Services\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('orders.index', [
            'orders' => Order::query()
                ->withCount('orderLines')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('orders.create', [
            'products' => Product::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'sku', 'barcode', 'name', 'sale_price']),
        ]);
    }

    public function store(Request $request, StockService $stockService): RedirectResponse
    {
        // Önce doğrulama: dizi gibi hatalı girdiler (string) çevirisinden
        // önce 500 üretmeden doğrulama hatası dönsün. Kırpma/boş→null
        // normalizasyonu yalnızca doğrulama geçerse, doğrulanmış veride
        // yapılır (ProductController::validatedData deseni).
        $validator = Validator::make($request->all(), [
            'external_order_no' => [
                'required',
                'string',
                'max:100',
                // external_package_id = external_order_no olduğundan benzersizlik
                // aynı kanal içinde bu alana göre kontrol edilir.
                Rule::unique('orders', 'external_package_id')->where('channel', Order::CHANNEL_MANUAL),
            ],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'cargo_company' => ['nullable', 'string', 'max:100'],
            'cargo_tracking_no' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'exists:products,id', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        // Doğrulama geçti: metin alanlarını kırp, boş opsiyonel alanları
        // null yap. Doğrulanan alanlar string/numeric olduğundan (string)
        // çevirisi burada güvenlidir; boşluk-only external_order_no
        // 'required' kuralında zaten reddedildi.
        $validated['external_order_no'] = trim((string) $validated['external_order_no']);

        foreach (['customer_name', 'cargo_company', 'cargo_tracking_no'] as $field) {
            $validated[$field] = isset($validated[$field]) && is_string($validated[$field]) && trim($validated[$field]) !== ''
                ? trim($validated[$field])
                : null;
        }

        if (isset($validated['lines']) && is_array($validated['lines'])) {
            foreach ($validated['lines'] as $index => $line) {
                if (is_array($line) && array_key_exists('unit_price', $line)) {
                    $validated['lines'][$index]['unit_price'] = is_string($line['unit_price'])
                        ? (trim($line['unit_price']) === '' ? null : trim($line['unit_price']))
                        : $line['unit_price'];
                }
            }
        }

        try {
            $order = DB::transaction(function () use ($validated, $stockService) {
                $order = Order::create([
                    'channel' => Order::CHANNEL_MANUAL,
                    'external_order_no' => $validated['external_order_no'],
                    'external_package_id' => $validated['external_order_no'],
                    'status' => Order::STATUS_OPEN,
                    'customer_name' => $validated['customer_name'] ?? null,
                    'cargo_company' => $validated['cargo_company'] ?? null,
                    'cargo_tracking_no' => $validated['cargo_tracking_no'] ?? null,
                    'raw_json' => null,
                ]);

                foreach ($validated['lines'] as $line) {
                    $product = Product::findOrFail((int) $line['product_id']);

                    // Birim fiyat verilmezse (null) ürünün güncel satış fiyatı kullanılır;
                    // ürünün de fiyatı yoksa null kalır.
                    $unitPrice = $line['unit_price'] ?? null;

                    $order->orderLines()->create([
                        'product_id' => $product->id,
                        'barcode' => $product->barcode,
                        'qty' => (int) $line['qty'],
                        'unit_price' => $unitPrice ?? $product->sale_price,
                        'scanned_qty' => 0,
                    ]);

                    // Stok sipariş kaydedilince düşer. 'order' reason'u ve
                    // sipariş id'si ref olarak kullanılır; aynı siparişin
                    // tekrar kaydedilmeye çalışılması StockService'in
                    // idempotentliğinden dolayı ikinci hareket yazmaz.
                    // product_id doğrulamada distinct olduğundan ürün
                    // başına tek hareket oluşur.
                    $stockService->record(
                        $product,
                        -(int) $line['qty'],
                        'order',
                        'order',
                        (string) $order->id,
                    );
                }

                return $order;
            });
        } catch (QueryException $exception) {
            // Yarış durumunda benzersizlik kontrolü geçse de veritabanı reddedebilir.
            if ($this->isUniqueViolation($exception)) {
                return back()
                    ->withErrors(['external_order_no' => 'Bu sipariş numarası zaten kullanılıyor.'])
                    ->withInput();
            }

            throw $exception;
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Sipariş oluşturuldu.');
    }

    public function show(Order $order): View
    {
        return view('orders.show', [
            'order' => $order->load('orderLines.product'),
        ]);
    }

    public function packSearch(): View
    {
        return view('orders.pack-search');
    }

    public function lookupPack(Request $request): RedirectResponse
    {
        $validated = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:255'],
        ])->validate();

        $code = trim((string) $validated['code']);

        $order = Order::query()
            ->where('external_order_no', $code)
            ->orWhere('cargo_tracking_no', $code)
            ->orderByDesc('id')
            ->first();

        if ($order === null) {
            return back()
                ->with('error', 'Bu sipariş ya da kargo numarası bulunamadı: '.$code)
                ->withInput();
        }

        return redirect()->route('orders.pack', $order);
    }

    public function pack(Order $order): View
    {
        return view('orders.pack', [
            'order' => $order->load('orderLines.product'),
        ]);
    }

    public function scan(Order $order, Request $request, PackScanService $packScanService): RedirectResponse
    {
        $barcode = $request->input('barcode');

        if (! is_string($barcode) || trim($barcode) === '') {
            return redirect()
                ->route('orders.pack', $order)
                ->with('scan_result', ['type' => 'error', 'message' => 'Barkod okunamadı.']);
        }

        $result = $packScanService->scan($order->id, $barcode);

        return redirect()
            ->route('orders.pack', $order)
            ->with('scan_result', $result);
    }

    public function closePack(Order $order): RedirectResponse
    {
        $error = null;

        DB::transaction(function () use ($order, &$error): void {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null) {
                $error = 'Sipariş bulunamadı.';

                return;
            }

            if ($lockedOrder->status === Order::STATUS_PACKED) {
                $error = 'Sipariş zaten paketlendi.';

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

            $incomplete = $lines->contains(fn ($line) => (int) $line->scanned_qty < (int) $line->qty);

            if ($incomplete) {
                $error = 'Tüm adetler okutulmadan paket kapatılamaz.';

                return;
            }

            // Stok, sipariş kaydı sırasında düştü; kapatmada hareket yazılmaz.
            $lockedOrder->update(['status' => Order::STATUS_PACKED]);
        });

        if ($error !== null) {
            return redirect()
                ->route('orders.pack', $order)
                ->with('error', $error);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Paket kapatıldı.');
    }

    public function cancel(Order $order, StockService $stockService): RedirectResponse
    {
        $error = null;

        DB::transaction(function () use ($order, $stockService, &$error): void {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null) {
                $error = 'Sipariş bulunamadı.';

                return;
            }

            if ($lockedOrder->status === Order::STATUS_PACKED) {
                $error = 'Paketlenmiş sipariş iptal edilemez.';

                return;
            }

            if ($lockedOrder->status === Order::STATUS_CANCELLED) {
                $error = 'Sipariş zaten iptal edilmiş.';

                return;
            }

            foreach ($lockedOrder->orderLines()->get() as $line) {
                // Ürünü silinmiş (product_id NULL) satırlar için stok
                // hareketi yazılmaz.
                if ($line->product_id === null) {
                    continue;
                }

                // 'order' reason'undan farklı 'order_cancel' kullanılır;
                // aksi hâlde aynı UNIQUE anahtarı (ref_type, ref_id,
                // product_id, reason) ters harekete çarpar.
                $stockService->record(
                    $line->product_id,
                    (int) $line->qty,
                    'order_cancel',
                    'order',
                    (string) $lockedOrder->id,
                );
            }

            $lockedOrder->update(['status' => Order::STATUS_CANCELLED]);
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Sipariş iptal edildi.');
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;

        // PostgreSQL: 23505; SQLite: 23000. Mesaj kontrolü de ek güvenlik.
        return $sqlState === '23505'
            || $sqlState === '23000'
            || $exception->getCode() === '23505'
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
