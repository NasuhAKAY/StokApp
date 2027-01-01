<?php

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\PackScanService;
use App\Services\StockService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Zorunlu doğrulama testleri (1-7). Mevcut PackingTest.php'ye dokunmadan,
 * benzersiz yardımcı adlarıyla yazıldı. Canlı pazaryeri API'si çağrılmaz;
 * siparişler factory ile, stok hareketleri StockService ile kurulur.
 * tests/Support/seed_stock_movement.php bu dosyada kullanılmaz.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
});

function packVerifyOrder(array $lines, string $status = Order::STATUS_OPEN): Order
{
    $order = Order::factory()->create([
        'external_order_no' => 'MAN-VERIFY-'.Str::upper(Str::random(6)),
        'status' => $status,
    ]);
    $order->external_package_id = $order->external_order_no;
    $order->save();

    foreach ($lines as $line) {
        OrderLine::factory()->create(array_merge(['order_id' => $order->id], $line));
    }

    return $order->fresh();
}

// Zorunlu 1a: Livewire Pack::close() — tüm satırlar okutulduysa yalnızca
// durum STATUS_PACKED olur; stok sipariş kaydı anında düştüğü için
// kapatma hiçbir stok hareketi yazmaz.
it('Livewire close only marks the pack packed and writes no stock movement', function () {
    $product = Product::factory()->create(['barcode' => '001112223333']);
    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $order = packVerifyOrder([
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 2],
    ]);

    $movementsBefore = StockMovement::count();

    $this->actingAs($this->user);

    $testable = app('livewire')
        ->test('orders.pack', ['order_id' => $order->id])
        ->call('scan', '001112223333')
        ->call('scan', '001112223333')
        ->call('close');

    expect($order->fresh()->status)->toBe(Order::STATUS_PACKED)
        ->and($testable->instance()->complete)->toBe(false)
        ->and(StockMovement::count())->toBe($movementsBefore)
        ->and(StockMovement::query()
            ->where('product_id', $product->id)
            ->where('reason', 'order')
            ->where('ref_type', 'order')
            ->where('ref_id', (string) $order->id)
            ->count())->toBe(0)
        ->and($service->stockFor($product))->toBe(10);
});

// Zorunlu 1b: Livewire Pack::close() — eksik satırda reddetmeli.
it('Livewire close rejects an incomplete line', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $this->actingAs($this->user);

    $testable = app('livewire')
        ->test('orders.pack', ['order_id' => $order->id])
        ->call('scan', '001112223333')
        ->call('close');

    expect($order->fresh()->status)->toBe(Order::STATUS_OPEN)
        ->and($testable->instance()->complete)->toBe(false)
        ->and($testable->instance()->scanResult)->toBe([
            'type' => 'error',
            'message' => 'Tüm adetler okutulmadan paket kapatılamaz.',
        ]);
});

// Zorunlu 1c: Çift kapatma hiçbir stok hareketi yazmamalı ve durumu
// STATUS_PACKED bırakmalı (stok sipariş kaydı anında düşer).
it('double Livewire close writes no stock movement and stays packed', function () {
    $product = Product::factory()->create(['barcode' => '001112223333']);
    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $order = packVerifyOrder([
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 1],
    ]);

    $movementsBefore = StockMovement::count();

    $this->actingAs($this->user);

    app('livewire')
        ->test('orders.pack', ['order_id' => $order->id])
        ->call('scan', '001112223333')
        ->call('close')
        ->call('close');

    expect($order->fresh()->status)->toBe(Order::STATUS_PACKED)
        ->and(StockMovement::count())->toBe($movementsBefore)
        ->and(StockMovement::query()
            ->where('product_id', $product->id)
            ->where('reason', 'order')
            ->where('ref_type', 'order')
            ->where('ref_id', (string) $order->id)
            ->count())->toBe(0)
        ->and($service->stockFor($product))->toBe(10);
});

// Zorunlu 2: Tarama `complete` durumunu güncellemeli.
it('scan refreshes the complete property in the Livewire pack component', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $this->actingAs($this->user);

    $testable = app('livewire')->test('orders.pack', ['order_id' => $order->id]);

    $testable->call('scan', '001112223333')->assertSet('complete', false);
    $testable->call('scan', '001112223333')->assertSet('complete', true);

    expect($order->fresh()->orderLines()->first()->scanned_qty)->toBe(2);
});

// Zorunlu 3: Misafir Livewire update ucuna ve paketleme HTTP rotalarına erişememeli.
it('guests cannot use the Livewire update endpoint or the packing HTTP routes', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    // Livewire::test middleware'i baypas eder; snapshot yalnızca gerçek bir
    // update isteğini taklit etmek için alınır, kontrol ham POST ile yapılır.
    $testable = app('livewire')->test('orders.pack', ['order_id' => $order->id]);
    $uri = app('livewire')->getUpdateUri();

    $this->actingAsGuest();

    $response = $this->post($uri, [
        'components' => [[
            'snapshot' => json_encode($testable->getData()),
            'calls' => [['method' => 'scan', 'params' => ['001112223333'], 'path' => '']],
            'updates' => [],
        ]],
    ], [
        'X-Livewire' => true,
        'Content-Type' => 'application/json',
    ]);

    expect(in_array($response->status(), [302, 401, 403], true))->toBeTrue();

    if ($response->status() === 302) {
        $response->assertRedirect(route('login'));
    }

    $this->actingAsGuest()->get(route('orders.pack', $order))->assertRedirect(route('login'));
    $this->actingAsGuest()->post(route('orders.pack.scan', $order), ['barcode' => '001112223333'])
        ->assertRedirect(route('login'));
    $this->actingAsGuest()->post(route('orders.pack.close', $order))->assertRedirect(route('login'));

    expect($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0)
        ->and($order->fresh()->status)->toBe(Order::STATUS_OPEN);
});

// Zorunlu 4: Olmayan order_id mount'ta 404 vermeli, 500 değil.
it('mounting the pack component with a nonexistent order id returns 404', function () {
    $this->actingAs($this->user);

    // Livewire test harness'ı HttpException'ı yanıt olarak dönüştürür
    // (RequestBroker: withoutExceptionHandling([HttpException::class, ...])).
    // Fırlatılması hâlinde de aynı 404'ü doğrula; 500 kabul edilemez.
    try {
        $testable = app('livewire')->test('orders.pack', ['order_id' => 999999999]);
        $testable->assertStatus(404);
    } catch (HttpResponseException|HttpException $exception) {
        $status = $exception instanceof HttpResponseException
            ? $exception->getResponse()->getStatusCode()
            : $exception->getStatusCode();

        expect($status)->toBe(404);
    }
});

// Zorunlu 5: Aynı barkodlu iki satırda ilk dolan satırdan ikinciye geçilmeli.
it('PackScanService moves to the second line when the first same-barcode line is filled', function () {
    // products.barcode UNIQUE: aynı barkodlu iki ürün satırı oluşamaz.
    // İki satır aynı ürüne işaret eder; tarama mantığı yalnızca barkod +
    // dolmamış satırı arar.
    $product = Product::factory()->create(['barcode' => '001112223333']);

    $order = packVerifyOrder([
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 1],
        ['product_id' => $product->id, 'barcode' => '001112223333', 'qty' => 1],
    ]);

    $service = app(PackScanService::class);

    expect($service->scan($order->id, '001112223333'))
        ->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/1)']);

    $lines = $order->fresh()->orderLines()->orderBy('id')->get();
    expect((int) $lines[0]->scanned_qty)->toBe(1)
        ->and((int) $lines[1]->scanned_qty)->toBe(0);

    expect($service->scan($order->id, '001112223333'))
        ->toBe(['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/1)']);

    $lines = $order->fresh()->orderLines()->orderBy('id')->get();
    expect((int) $lines[0]->scanned_qty)->toBe(1)
        ->and((int) $lines[1]->scanned_qty)->toBe(1);

    expect($service->scan($order->id, '001112223333')['type'])->toBe('error');
});

it('Livewire complete stays false until both same-barcode lines are scanned', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 1],
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $this->actingAs($this->user);

    $testable = app('livewire')->test('orders.pack', ['order_id' => $order->id]);

    $testable->call('scan', '001112223333')->assertSet('complete', false);
    $testable->call('scan', '001112223333')->assertSet('complete', true);

    $lines = $order->fresh()->orderLines()->orderBy('id')->get();
    expect((int) $lines[0]->scanned_qty)->toBe(1)
        ->and((int) $lines[1]->scanned_qty)->toBe(1);
});

// Zorunlu 6: HTTP POST orders.pack.scan gerçek tarama yapmalı (stub değil).
it('HTTP pack scan increments scanned_qty for a correct barcode', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2],
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.pack.scan', $order), ['barcode' => '001112223333'])
        ->assertRedirect(route('orders.pack', $order))
        ->assertSessionHas('scan_result', ['type' => 'ok', 'message' => 'Doğru: 001112223333 (1/2)']);

    expect($order->fresh()->orderLines()->first()->scanned_qty)->toBe(1);
});

it('HTTP pack scan reports an unknown barcode without changing scanned_qty', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 1],
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.pack.scan', $order), ['barcode' => '000000000000'])
        ->assertRedirect(route('orders.pack', $order))
        ->assertSessionHas('scan_result', ['type' => 'error', 'message' => 'Bu barkod siparişte yok: 000000000000']);

    expect($order->fresh()->orderLines()->first()->scanned_qty)->toBe(0);
});

// Zorunlu 7: HTTP closePack() eksik satırda reddetmeli, tamamlandığında kapatmalı.
it('HTTP closePack rejects an incomplete line', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2, 'scanned_qty' => 1],
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.pack.close', $order))
        ->assertRedirect(route('orders.pack', $order))
        ->assertSessionHas('error');

    expect($order->fresh()->status)->toBe(Order::STATUS_OPEN);
});

it('HTTP closePack closes a fully scanned order', function () {
    $order = packVerifyOrder([
        ['barcode' => '001112223333', 'qty' => 2, 'scanned_qty' => 2],
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.pack.close', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('success');

    expect($order->fresh()->status)->toBe(Order::STATUS_PACKED);
});
