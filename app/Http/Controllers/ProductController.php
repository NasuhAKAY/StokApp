<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    // Arama ve listeleme Livewire bileşeni (App\Livewire\Products\Index) tarafından yapılır.
    public function index(): View
    {
        return view('products.index');
    }

    public function create(): View
    {
        return view('products.create', [
            'product' => new Product,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Product::create($this->validatedData($request));

        return redirect()
            ->route('products.index')
            ->with('success', 'Ürün eklendi.');
    }

    public function edit(Product $product): View
    {
        return view('products.edit', [
            'product' => $product,
            'stock' => $product->stock(),
            'movements' => $product->stockMovements()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function storeStockAdjustment(Request $request, Product $product, StockService $stockService): RedirectResponse
    {
        // Ürün formunun hatalarıyla karışmasın diye ayrı bir hata torbası kullan.
        $validator = Validator::make($request->all(), [
            'type' => ['required', 'in:stock_in,stock_out'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            // Her form gösteriminde üretilen tek seferlik anahtar; çift tıklama
            // aynı anahtarla tekrar geldiğinde StockService kayıt oluşturmaz.
            'idempotency_key' => ['required', 'uuid'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator, 'stock')->withInput();
        }

        $validated = $validator->validated();
        $qty = $validated['type'] === 'stock_in'
            ? (int) $validated['quantity']
            : -(int) $validated['quantity'];

        $stockService->record(
            $product,
            $qty,
            $validated['type'],
            'manual_adjustment',
            $validated['idempotency_key'],
        );

        $message = $validated['type'] === 'stock_in' ? 'Stok girişi kaydedildi.' : 'Stok çıkışı kaydedildi.';

        return redirect()
            ->route('products.edit', $product)
            ->with('success', $message.' Mevcut stok: '.$product->stock().'.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($this->validatedData($request, $product));

        return redirect()
            ->route('products.index')
            ->with('success', 'Ürün güncellendi.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->hasStockMovements()) {
            return redirect()
                ->route('products.index')
                ->with('error', 'Bu ürünün stok hareketi olduğu için silinemez.');
        }

        if (! $product->delete()) {
            return redirect()
                ->route('products.index')
                ->with('error', 'Ürün silinemedi.');
        }

        return redirect()
            ->route('products.index')
            ->with('success', 'Ürün silindi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Product $product = null): array
    {
        $validated = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($product?->id),
            ],
            // Metin olarak doğrula; integer'a çevirme, baştaki sıfırlar kaybolur.
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'barcode')->ignore($product?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ]);

        $validated['sku'] = trim((string) $validated['sku']);
        $validated['name'] = trim((string) $validated['name']);
        $validated['barcode'] = isset($validated['barcode']) && trim((string) $validated['barcode']) !== ''
            ? trim((string) $validated['barcode'])
            : null;
        $validated['image_url'] = isset($validated['image_url']) && trim((string) $validated['image_url']) !== ''
            ? trim((string) $validated['image_url'])
            : null;

        return $validated;
    }
}
