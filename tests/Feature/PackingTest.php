<?php

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function packingOrder(array $lines, string $status = Order::STATUS_OPEN): Order
{
    $order = Order::factory()->create([
        'external_order_no' => 'MAN-PACK-'.Str::upper(Str::random(6)),
        'status' => $status,
    ]);
    $order->external_package_id = $order->external_order_no;
    $order->save();

    foreach ($lines as $line) {
        OrderLine::factory()->create(array_merge(['order_id' => $order->id], $line));
    }

    return $order->fresh();
}

/**
 * Livewire bileşeni üzerinden barkod okutma. Bileşen tek istekle
 * doğrulamayı, stok güncellemesini ve oturum geri bildirımını birlikte
 * yapar; sayfa yenilenmez, barkod alanı silinip tekrar odaklanır.
 */
function scanComponent(Order $order, string $barcode): Testable
{
    // Livewire'in test API'si: bileşeni tek bir istekle çağırır ve son
    // durumu (render edilmiş HTML + bileşen nesnesi) döndürür.
    $testable = app('livewire')
        ->test('orders.pack', ['order_id' => $order->id])
        ->call('scan', $barcode);

    return $testable;
}

it('redirects guests from pack, scan and close to the login page', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $this->actingAsGuest()->get(route('orders.pack', $order))->assertRedirect(route('login'));
    $this->actingAsGuest()->post(route('orders.pack.scan', $order), ['barcode' => '001112223333'])
        ->assertRedirect(route('login'));
    $this->actingAsGuest()->post(route('orders.pack.close', $order))->assertRedirect(route('login'));

    expect($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0)
        ->and($order->fresh()->status)->toBe(Order::STATUS_OPEN);
});

it('shows the pack page with lines for an authenticated user', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $html = $this->actingAs($this->user)
        ->get(route('orders.pack', $order))
        ->assertOk()
        ->content();

    expect($html)
        ->toContain('Paketle '.$order->external_order_no)
        ->and($html)->toContain('001112223333')
        ->and($html)->toContain('Paketi Kapat')
        ->and($html)->toContain('Barkod okut (USB okuyucu veya elle yaz, Enter\'a bas)');
});

it('increments scanned_qty for a correct barcode scan', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $testable = scanComponent($order, '001112223333');

    expect($testable->instance()->scanResult)->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/2)'])
        ->and($testable->instance()->barcode)->toBe('')
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);
});

it('matches the barcode snapshot, not the current product barcode', function () {
    $product = Product::factory()->create(['barcode' => '001112223333']);
    $order = packingOrder([
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 1],
    ]);
    $product->update(['barcode' => '009999887777']);

    $testable = scanComponent($order, '009999887777');

    expect($testable->instance()->scanResult)->toBe(['type' => 'error', 'message' => 'Bu barkod siparişte yok: 009999887777'])
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0);

    $testable = scanComponent($order, '001112223333');

    expect($testable->instance()->scanResult)->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/1)'])
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);
});

it('rejects an unknown barcode without changing scanned_qty', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $testable = scanComponent($order, '000000000000');

    expect($testable->instance()->scanResult)->toBe(['type' => 'error', 'message' => 'Bu barkod siparişte yok: 000000000000'])
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0);
});

it('rejects an excess scan beyond the ordered qty', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $testable = scanComponent($order, '001112223333');

    expect($testable->instance()->scanResult)->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/1)'])
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);

    $testable = scanComponent($order, '001112223333');

    expect($testable->instance()->scanResult)->toBe(['type' => 'error', 'message' => 'Fazla okutma: 001112223333 zaten tam okutuldu.'])
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);
});

it('does not scan on packed or cancelled orders', function () {
    foreach ([Order::STATUS_PACKED, Order::STATUS_CANCELLED] as $status) {
        $order = packingOrder([
            ['barcode' => '001112223333', 'qty' => 1],
        ], $status);

        $testable = scanComponent($order, '001112223333');

        expect($testable->instance()->scanResult)->toBe(['type' => 'error', 'message' => 'Yalnızca açık siparişe barkod okutulabilir.'])
            ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0);
    }
});

it('blocks closing while a line is incomplete', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $testable = scanComponent($order, '001112223333');

    $this->actingAs($this->user)
        ->post(route('orders.pack.close', $order))
        ->assertRedirect(route('orders.pack', $order))
        ->assertSessionHas('error');

    expect($order->fresh()->status)->toBe(Order::STATUS_OPEN);
});

it('blocks closing when a line has no barcode', function () {
    $order = packingOrder([
        ['barcode' => null, 'qty' => 1],
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.pack.close', $order))
        ->assertRedirect(route('orders.pack', $order))
        ->assertSessionHas('error');

    expect($order->fresh()->status)->toBe(Order::STATUS_OPEN);
});

it('closes the pack when every line is fully scanned and writes no stock movement', function () {
    $product = Product::factory()->create(['barcode' => '001112223333']);
    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $order = packingOrder([
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 2],
        ['barcode' => '004445556666', 'qty' => 1],
    ]);
    $movementsBefore = StockMovement::count();

    $testable = scanComponent($order, '001112223333');
    $testable = scanComponent($order, '001112223333');
    $testable = scanComponent($order, '004445556666');

    $this->actingAs($this->user)
        ->post(route('orders.pack.close', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('success');

    expect($order->fresh()->status)->toBe(Order::STATUS_PACKED)
        ->and(StockMovement::count())->toBe($movementsBefore)
        ->and($service->stockFor($product))->toBe(10);
});

it('rejects closing an already packed or cancelled order without changes', function () {
    foreach ([Order::STATUS_PACKED, Order::STATUS_CANCELLED] as $status) {
        $order = packingOrder([
            ['barcode' => '001112223333', 'qty' => 1, 'scanned_qty' => 1],
        ], $status);

        $this->actingAs($this->user)
            ->post(route('orders.pack.close', $order))
            ->assertRedirect(route('orders.pack', $order))
            ->assertSessionHas('error');

        expect($order->fresh()->status)->toBe($status);
    }
});

it('shows the pack link only for open orders', function () {
    $open = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $this->actingAs($this->user)
        ->get(route('orders.show', $open))
        ->assertOk()
        ->assertSee(route('orders.pack', $open), false);

    $packed = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1, 'scanned_qty' => 1],
    ], Order::STATUS_PACKED);

    $this->actingAs($this->user)
        ->get(route('orders.show', $packed))
        ->assertOk()
        ->assertDontSee(route('orders.pack', $packed), false);
});

it('renders the Livewire pack component and keeps the barcode field focused', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $testable = app('livewire')
        ->test('orders.pack', ['order_id' => $order->id])
        ->call('scan', '001112223333');

    $html = $testable->html();

    expect($html)
        ->toContain('data-scan-result="ok"')
        ->and($html)->toContain('Doğru: 001112223333 (1/2)')
        ->and($html)->toContain('wire:submit="scan"')
        ->and($html)->toContain('wire:model="barcode"')
        ->and($html)->toContain('Barkod okut (USB okuyucu veya elle yaz, Enter\'a bas)')
        ->and($html)->toContain('Paketi Kapat');
});

it('reports the component as a Livewire component in the rendered view', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $html = $this->actingAs($this->user)
        ->get(route('orders.pack', $order))
        ->assertOk()
        ->content();

    // Livewire 4, bileşen kök etiketine wire:id ve wire:name ekler;
    // data-component / wire:key özniteliği render edilmez.
    expect($html)
        ->toContain('wire:name="orders.pack"')
        ->and($html)->toMatch('/\bwire:id="[^"]+"/')
        ->and($html)->toContain('id="barcode"')
        ->and($html)->toContain('wire:model="barcode"')
        ->and($html)->toContain('001112223333')
        ->and($html)->toContain('Paketi Kapat');
});

it('reports the component state as Livewire component properties', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $testable = app('livewire')
        ->test('orders.pack', ['order_id' => $order->id]);

    expect($testable->instance()->scanResult)->toBe([])
        ->and($testable->instance()->complete)->toBe(false)
        ->and($testable->instance()->hasUnmatched)->toBe(false)
        ->and($testable->instance()->isOpen)->toBe(true);

    $testable = scanComponent($order, '001112223333');

    expect($testable->instance()->scanResult)->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/2)'])
        ->and($testable->instance()->barcode)->toBe('')
        ->and($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);
});

it('renders the closed-pack state when every line is fully scanned', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1, 'scanned_qty' => 1],
    ]);

    $html = $this->actingAs($this->user)
        ->get(route('orders.pack', $order))
        ->content();

    expect($html)
        ->toContain('Paketi Kapat')
        ->and($html)->not->toContain('disabled="true"')
        ->and($html)->not->toContain('disabled="1"')
        ->and($html)->not->toContain('tüm adetleri okutun');

    // "disabled" kelimesi Tailwind sınıflarında (disabled:cursor-not-allowed) da
    // geçtiği için yalnızca butonun gerçek disabled özniteliğini kontrol et.
    expect((string) preg_replace('/disabled:[a-z-]+/i', '', $html))
        ->not->toContain('disabled=');
});

it('renders the packed-order notice for a packed order', function () {
    $order = packingOrder([
        ['barcode' => '001112223333', 'qty' => 1, 'scanned_qty' => 1],
    ], Order::STATUS_PACKED);

    $html = $this->actingAs($this->user)
        ->get(route('orders.pack', $order))
        ->content();

    expect($html)
        ->toContain('paketlendi')
        ->and($html)->toContain('barkod okutulamaz');
});
