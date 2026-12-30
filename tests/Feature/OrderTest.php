<?php

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('redirects guests from orders index, create, store and show to the login page', function () {
    $order = Order::factory()->create();
    $product = Product::factory()->create();

    $this->get(route('orders.index'))->assertRedirect(route('login'));
    $this->get(route('orders.create'))->assertRedirect(route('login'));
    $this->post(route('orders.store'), [
        'external_order_no' => 'MISAFIR-001',
        'lines' => [
            ['product_id' => $product->id, 'qty' => 1],
        ],
    ])->assertRedirect(route('login'));
    $this->get(route('orders.show', $order))->assertRedirect(route('login'));

    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_lines', 0);
});

it('creates an order with its lines and applies the manual defaults', function () {
    $first = Product::factory()->create([
        'sku' => 'ORD-001',
        'barcode' => '001234567890',
        'name' => 'İlk Ürün',
        'sale_price' => 25.50,
    ]);
    $second = Product::factory()->create([
        'sku' => 'ORD-002',
        'barcode' => '009876543210',
        'name' => 'İkinci Ürün',
        'sale_price' => 40.00,
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-1001',
            'customer_name' => 'Ayşe Yılmaz',
            'cargo_company' => 'Yurtiçi Kargo',
            'cargo_tracking_no' => 'TRK123456',
            'lines' => [
                ['product_id' => $first->id, 'qty' => 2, 'unit_price' => '99.99'],
                // unit_price verilmezse ürünün sale_price'ı kullanılmalı.
                ['product_id' => $second->id, 'qty' => 3],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_lines', 2);

    $order = Order::where('external_order_no', 'MAN-1001')->first();

    expect($order)->not->toBeNull()
        ->and($order->channel)->toBe(Order::CHANNEL_MANUAL)
        ->and($order->channel)->toBe('manual')
        ->and($order->external_package_id)->toBe('MAN-1001')
        ->and($order->status)->toBe(Order::STATUS_OPEN)
        ->and($order->status)->toBe('open')
        ->and($order->customer_name)->toBe('Ayşe Yılmaz')
        ->and($order->cargo_company)->toBe('Yurtiçi Kargo')
        ->and($order->cargo_tracking_no)->toBe('TRK123456')
        ->and($order->raw_json)->toBeNull();

    $this->assertDatabaseHas('orders', [
        'channel' => 'manual',
        'external_order_no' => 'MAN-1001',
        'external_package_id' => 'MAN-1001',
        'status' => 'open',
    ]);

    $lines = $order->orderLines()->orderBy('product_id')->get();

    expect($lines)->toHaveCount(2);

    $firstLine = $lines->firstWhere('product_id', $first->id);
    $secondLine = $lines->firstWhere('product_id', $second->id);

    expect($firstLine)->not->toBeNull()
        ->and($firstLine->barcode)->toBe('001234567890')
        ->and($firstLine->qty)->toBe(2)
        ->and((float) $firstLine->unit_price)->toBe(99.99)
        ->and($firstLine->scanned_qty)->toBe(0);

    expect($secondLine)->not->toBeNull()
        ->and($secondLine->barcode)->toBe('009876543210')
        ->and($secondLine->qty)->toBe(3)
        ->and((float) $secondLine->unit_price)->toBe(40.00)
        ->and($secondLine->scanned_qty)->toBe(0);

    // Yönlendirme oluşturulan siparişin detayına gitmeli.
    $this->actingAs($this->user)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('MAN-1001');
});

it('uses an empty unit_price as the product sale price', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-EMPTY-PRICE',
        'barcode' => '005555555555',
        'sale_price' => 33.25,
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-1002',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1, 'unit_price' => ''],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $line = OrderLine::first();

    expect($line)->not->toBeNull()
        ->and((float) $line->unit_price)->toBe(33.25)
        ->and($line->barcode)->toBe('005555555555')
        ->and($line->scanned_qty)->toBe(0);
});

it('deducts stock with one negative order movement per line when an order is created', function () {
    $first = Product::factory()->create([
        'sku' => 'ORD-STOCK-001',
        'barcode' => '001111222333',
        'sale_price' => 10.00,
    ]);
    $second = Product::factory()->create([
        'sku' => 'ORD-STOCK-002',
        'barcode' => '004444555666',
        'sale_price' => 20.00,
    ]);

    $service = app(StockService::class);
    $service->record($first, 10, 'opening', 'manual_adjustment', (string) Str::uuid());
    $service->record($second, 7, 'opening', 'manual_adjustment', (string) Str::uuid());

    expect($service->stockFor($first))->toBe(10)
        ->and($service->stockFor($second))->toBe(7);

    $payload = [
        'external_order_no' => 'MAN-2001',
        'lines' => [
            ['product_id' => $first->id, 'qty' => 2],
            ['product_id' => $second->id, 'qty' => 3],
        ],
    ];

    $this->actingAs($this->user)
        ->post(route('orders.store'), $payload)
        ->assertRedirect()
        ->assertSessionHas('success');

    $order = Order::where('external_order_no', 'MAN-2001')->firstOrFail();

    // Açılış hareketlerine ek olarak satır başına tek 'order' hareketi.
    $this->assertDatabaseCount('stock_movements', 4);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $first->id,
        'qty' => -2,
        'reason' => 'order',
        'ref_type' => 'order',
        'ref_id' => (string) $order->id,
    ]);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $second->id,
        'qty' => -3,
        'reason' => 'order',
        'ref_type' => 'order',
        'ref_id' => (string) $order->id,
    ]);

    expect($service->stockFor($first))->toBe(8)
        ->and($service->stockFor($second))->toBe(4)
        ->and($first->fresh()->stock())->toBe(8)
        ->and($second->fresh()->stock())->toBe(4);

    // Aynı sipariş numarası tekrar denetlenirse ikinci stok hareketi yazılmaz.
    $this->actingAs($this->user)
        ->post(route('orders.store'), $payload)
        ->assertSessionHasErrors('external_order_no');

    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_lines', 2);
    $this->assertDatabaseCount('stock_movements', 4);

    expect($service->stockFor($first))->toBe(8)
        ->and($service->stockFor($second))->toBe(4);
});

it('rejects a second order with the same external_order_no and keeps only the first', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-DUP-001',
        'barcode' => '002222333444',
        'sale_price' => 10.00,
    ]);
    $payload = [
        'external_order_no' => 'MAN-DUP-1',
        'lines' => [
            ['product_id' => $product->id, 'qty' => 1],
        ],
    ];

    $this->actingAs($this->user)
        ->post(route('orders.store'), $payload)
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($this->user)
        ->post(route('orders.store'), $payload)
        ->assertSessionHasErrors('external_order_no');

    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_lines', 1);
});

it('requires an external_order_no', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
        ])
        ->assertSessionHasErrors('external_order_no');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects an order without lines', function () {
    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-NOLINES-1',
            'lines' => [],
        ])
        ->assertSessionHasErrors('lines');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects an order with missing lines', function () {
    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-NOLINES-2',
        ])
        ->assertSessionHasErrors('lines');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects a line with qty zero', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-QTY0',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 0],
            ],
        ])
        ->assertSessionHasErrors('lines.0.qty');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects a line with a non-existent product_id', function () {
    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-NOPRODUCT',
            'lines' => [
                ['product_id' => 999999, 'qty' => 1],
            ],
        ])
        ->assertSessionHasErrors('lines.0.product_id');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects the same product twice in one order', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-DUP-PRODUCT',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1],
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])
        ->assertSessionHasErrors('lines.1.product_id');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('shows the order in the list and on its detail page', function () {
    $order = Order::factory()->create([
        'external_order_no' => 'MAN-LIST-1',
        'external_package_id' => 'MAN-LIST-1',
        'customer_name' => 'Listelenen Müşteri',
    ]);
    OrderLine::factory()->create([
        'order_id' => $order->id,
        'qty' => 2,
        'scanned_qty' => 0,
    ]);

    $this->actingAs($this->user)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('MAN-LIST-1')
        ->assertSee('Listelenen Müşteri');

    $this->actingAs($this->user)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('MAN-LIST-1')
        ->assertSee('Listelenen Müşteri');
});

it('shows the create form to an authenticated user', function () {
    $this->actingAs($this->user)
        ->get(route('orders.create'))
        ->assertOk();
});

it('enforces the unique constraint on channel and external_package_id at the database level', function () {
    Order::factory()->create([
        'channel' => Order::CHANNEL_MANUAL,
        'external_order_no' => 'MAN-DB-1',
        'external_package_id' => 'MAN-DB-1',
    ]);

    // Bu test son sorgu olarak bırakılır: PostgreSQL'de yakalanmış bir
    // QueryException, RefreshDatabase'in dış transaction'ını bozar; ardından
    // yapılan sorgular "In failed sql transaction" hatası verir. Bu yüzden
    // burada QueryException doğrulandıktan sonra başka sorgu yapılmaz.
    expect(fn () => Order::factory()->create([
        'channel' => Order::CHANNEL_MANUAL,
        'external_order_no' => 'MAN-DB-OTHER',
        'external_package_id' => 'MAN-DB-1',
    ]))->toThrow(QueryException::class);
});

it('allows the same external_package_id in a different channel', function () {
    Order::factory()->create([
        'channel' => Order::CHANNEL_MANUAL,
        'external_order_no' => 'MAN-DB-1',
        'external_package_id' => 'MAN-DB-1',
    ]);

    // Kısıt bileşik: aynı external_package_id farklı kanalda kabul edilmeli.
    $otherChannel = Order::factory()->create([
        'channel' => 'trendyol',
        'external_order_no' => 'TY-DB-1',
        'external_package_id' => 'MAN-DB-1',
    ]);

    expect($otherChannel->exists)->toBeTrue();
    $this->assertDatabaseCount('orders', 2);
});

it('rejects an array external_order_no as a validation error, not a 500', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->from(route('orders.create'))
        ->post(route('orders.store'), [
            'external_order_no' => ['MAN-ARR'],
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('external_order_no');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('rejects an array unit_price as a validation error, not a 500', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->from(route('orders.create'))
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-ARR-PRICE',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1, 'unit_price' => ['99.99']],
            ],
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('lines.0.unit_price');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

it('keeps the barcode and unit_price snapshot when the product changes afterwards', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-SNAPSHOT-001',
        'barcode' => '001111000111',
        'name' => 'Snapshot Ürün',
        'sale_price' => 25.50,
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-SNAPSHOT-1',
            'lines' => [
                // unit_price verilmezse ürünün o anki sale_price'ı snapshot olmalı.
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $line = OrderLine::first();

    expect($line)->not->toBeNull()
        ->and($line->barcode)->toBe('001111000111')
        ->and((float) $line->unit_price)->toBe(25.50);

    $product->update([
        'barcode' => '009999888777',
        'sale_price' => 99.99,
    ]);

    expect($product->fresh()->barcode)->toBe('009999888777')
        ->and((float) $product->fresh()->sale_price)->toBe(99.99);

    $freshLine = $line->fresh();

    expect($freshLine->barcode)->toBe('001111000111')
        ->and((float) $freshLine->unit_price)->toBe(25.50)
        ->and($freshLine->qty)->toBe(2);
});

it('does not delete a product that was ordered because it now has stock movements', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-DEL-001',
        'barcode' => '003333444555',
        'name' => 'Silinecek Ürün',
        'sale_price' => 12.75,
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-DEL-1',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $order = Order::where('external_order_no', 'MAN-DEL-1')->firstOrFail();
    expect($order->orderLines()->first()->product_id)->toBe($product->id);

    // Sipariş oluşturulması 'order' stok hareketi yazdığı için ürün silinemez.
    $this->actingAs($this->user)
        ->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('products', ['id' => $product->id]);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('order_lines', 1);
    $this->assertDatabaseCount('stock_movements', 1);

    expect($order->orderLines()->first()->product_id)->toBe($product->id);

    $this->actingAs($this->user)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('MAN-DEL-1')
        ->assertSee('Silinecek Ürün')
        ->assertDontSee('Ürün silinmiş');
});

it('writes nothing when a valid line is mixed with an invalid line', function () {
    $existing = Order::factory()->create([
        'external_order_no' => 'MAN-PREEXISTING-1',
        'external_package_id' => 'MAN-PREEXISTING-1',
    ]);
    OrderLine::factory()->create([
        'order_id' => $existing->id,
        'qty' => 1,
    ]);

    $validProduct = Product::factory()->create();
    $invalidProduct = Product::factory()->create();

    $ordersBefore = Order::count();
    $linesBefore = OrderLine::count();

    $this->actingAs($this->user)
        ->from(route('orders.create'))
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-MIXED-1',
            'lines' => [
                ['product_id' => $validProduct->id, 'qty' => 1],
                ['product_id' => $invalidProduct->id, 'qty' => 0],
            ],
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('lines.1.qty');

    expect(Order::count())->toBe($ordersBefore)
        ->and(OrderLine::count())->toBe($linesBefore);

    $this->assertDatabaseMissing('orders', ['external_order_no' => 'MAN-MIXED-1']);
    $this->assertDatabaseCount('orders', $ordersBefore);
    $this->assertDatabaseCount('order_lines', $linesBefore);
});

it('rejects a negative unit_price', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->from(route('orders.create'))
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-NEG-PRICE',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 1, 'unit_price' => -10],
            ],
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('lines.0.unit_price');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);
});

// Yalnızca sunucu tarafı yeniden render kilidi: old('lines') seyrek
// indeksleri (0 ve 2) olduğu gibi render etmeli. JS nextIndex/klon
// davranışını tarayıcıda doğrulamıyor.
it('re-renders sparse old lines at indexes 0 and 2 after a validation error', function () {
    $first = Product::factory()->create([
        'sku' => 'ORD-SPARSE-001',
        'name' => 'Seyrek İlk Ürün',
    ]);
    $second = Product::factory()->create([
        'sku' => 'ORD-SPARSE-002',
        'name' => 'Seyrek İkinci Ürün',
    ]);

    $this->actingAs($this->user)
        ->from(route('orders.create'))
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-SPARSE-1',
            'lines' => [
                0 => ['product_id' => $first->id, 'qty' => 1, 'unit_price' => '11.11'],
                2 => ['product_id' => $second->id, 'qty' => 0, 'unit_price' => '22.22'],
            ],
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('lines.2.qty');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_lines', 0);

    $this->actingAs($this->user)
        ->get(route('orders.create'))
        ->assertOk()
        ->assertSee('name="lines[0][product_id]"', false)
        ->assertSee('name="lines[0][qty]"', false)
        ->assertSee('name="lines[0][unit_price]"', false)
        ->assertSee('name="lines[2][product_id]"', false)
        ->assertSee('name="lines[2][qty]"', false)
        ->assertSee('name="lines[2][unit_price]"', false)
        ->assertSee('id="lines-0-product_id"', false)
        ->assertSee('id="lines-2-product_id"', false)
        ->assertDontSee('name="lines[1][product_id]"', false)
        ->assertSee('value="11.11"', false)
        ->assertSee('value="22.22"', false);
});

it('cancels an open order and restores stock with order_cancel movements', function () {
    $first = Product::factory()->create([
        'sku' => 'ORD-CANCEL-001',
        'barcode' => '006666777888',
        'sale_price' => 10.00,
    ]);
    $second = Product::factory()->create([
        'sku' => 'ORD-CANCEL-002',
        'barcode' => '009999000111',
        'sale_price' => 20.00,
    ]);

    $service = app(StockService::class);
    $service->record($first, 10, 'opening', 'manual_adjustment', (string) Str::uuid());
    $service->record($second, 7, 'opening', 'manual_adjustment', (string) Str::uuid());

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-CANCEL-1',
            'lines' => [
                ['product_id' => $first->id, 'qty' => 2],
                ['product_id' => $second->id, 'qty' => 3],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $order = Order::where('external_order_no', 'MAN-CANCEL-1')->firstOrFail();

    expect($service->stockFor($first))->toBe(8)
        ->and($service->stockFor($second))->toBe(4);

    $this->actingAs($this->user)
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_CANCELLED]);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);

    // Oluşturma: 2 açılış + 2 'order'. İptal: satır başına 1 'order_cancel'.
    $this->assertDatabaseCount('stock_movements', 6);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $first->id,
        'qty' => 2,
        'reason' => 'order_cancel',
        'ref_type' => 'order',
        'ref_id' => (string) $order->id,
    ]);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $second->id,
        'qty' => 3,
        'reason' => 'order_cancel',
        'ref_type' => 'order',
        'ref_id' => (string) $order->id,
    ]);

    expect($service->stockFor($first))->toBe(10)
        ->and($service->stockFor($second))->toBe(7)
        ->and($first->fresh()->stock())->toBe(10)
        ->and($second->fresh()->stock())->toBe(7);
});

it('does not restore stock again when an already cancelled order is cancelled a second time', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-CANCEL-TWICE',
        'barcode' => '001122334455',
        'sale_price' => 10.00,
    ]);

    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $this->actingAs($this->user)
        ->post(route('orders.store'), [
            'external_order_no' => 'MAN-CANCEL-TWICE',
            'lines' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $order = Order::where('external_order_no', 'MAN-CANCEL-TWICE')->firstOrFail();

    $this->actingAs($this->user)
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('success');

    $movementsAfterFirstCancel = StockMovement::count();

    expect($service->stockFor($product))->toBe(10);

    $this->actingAs($this->user)
        ->from(route('orders.show', $order))
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('error', 'Sipariş zaten iptal edilmiş.');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_CANCELLED]);
    $this->assertDatabaseCount('stock_movements', $movementsAfterFirstCancel);

    expect($service->stockFor($product))->toBe(10);
});

it('does not cancel a packed order or restore its stock', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-PACKED-001',
        'barcode' => '007788990011',
        'sale_price' => 10.00,
    ]);

    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $order = Order::factory()->create([
        'external_order_no' => 'MAN-PACKED-1',
        'external_package_id' => 'MAN-PACKED-1',
        'status' => Order::STATUS_PACKED,
    ]);
    OrderLine::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'barcode' => '007788990011',
        'qty' => 2,
    ]);

    $this->actingAs($this->user)
        ->from(route('orders.show', $order))
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('error', 'Paketlenmiş sipariş iptal edilemez.');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_PACKED]);
    $this->assertDatabaseCount('stock_movements', 1);

    expect($service->stockFor($product))->toBe(10);

    // Tekrarlanan deneme de kilitli durumu görmeli: hareket sayısı
    // değişmemeli, durum packed kalmalı.
    $this->actingAs($this->user)
        ->from(route('orders.show', $order))
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('error', 'Paketlenmiş sipariş iptal edilemez.');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_PACKED]);
    $this->assertDatabaseCount('stock_movements', 1);

    expect($service->stockFor($product))->toBe(10);
});

it('redirects guests from the cancel route to the login page', function () {
    $order = Order::factory()->create(['status' => Order::STATUS_OPEN]);

    $this->post(route('orders.cancel', $order))->assertRedirect(route('login'));

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_OPEN]);
    $this->assertDatabaseCount('stock_movements', 0);
});

it('shows the cancel form only for open orders', function () {
    $open = Order::factory()->create([
        'external_order_no' => 'MAN-SHOW-OPEN',
        'external_package_id' => 'MAN-SHOW-OPEN',
        'status' => Order::STATUS_OPEN,
    ]);
    $packed = Order::factory()->create([
        'external_order_no' => 'MAN-SHOW-PACKED',
        'external_package_id' => 'MAN-SHOW-PACKED',
        'status' => Order::STATUS_PACKED,
    ]);
    $cancelled = Order::factory()->create([
        'external_order_no' => 'MAN-SHOW-CANCELLED',
        'external_package_id' => 'MAN-SHOW-CANCELLED',
        'status' => Order::STATUS_CANCELLED,
    ]);

    $this->actingAs($this->user)
        ->get(route('orders.show', $open))
        ->assertOk()
        ->assertSee('Açık')
        ->assertSee('Siparişi İptal Et')
        ->assertSee(route('orders.cancel', $open), false);

    $this->actingAs($this->user)
        ->get(route('orders.show', $packed))
        ->assertOk()
        ->assertSee('Paketlendi')
        ->assertDontSee('Siparişi İptal Et')
        ->assertDontSee(route('orders.cancel', $packed), false);

    $this->actingAs($this->user)
        ->get(route('orders.show', $cancelled))
        ->assertOk()
        ->assertSee('İptal edildi')
        ->assertDontSee('Siparişi İptal Et')
        ->assertDontSee(route('orders.cancel', $cancelled), false);
});

it('skips lines with a null product_id when cancelling and restores only matched lines', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-CANCEL-NULL',
        'barcode' => '002244668800',
        'sale_price' => 10.00,
    ]);

    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $order = Order::factory()->create([
        'external_order_no' => 'MAN-CANCEL-NULL-1',
        'external_package_id' => 'MAN-CANCEL-NULL-1',
        'status' => Order::STATUS_OPEN,
    ]);
    OrderLine::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'barcode' => '002244668800',
        'qty' => 2,
    ]);
    OrderLine::factory()->create([
        'order_id' => $order->id,
        'product_id' => null,
        'barcode' => '009988776655',
        'qty' => 5,
    ]);

    $this->actingAs($this->user)
        ->post(route('orders.cancel', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => Order::STATUS_CANCELLED]);
    $this->assertDatabaseCount('stock_movements', 2);
    $this->assertDatabaseHas('stock_movements', [
        'product_id' => $product->id,
        'qty' => 2,
        'reason' => 'order_cancel',
        'ref_type' => 'order',
        'ref_id' => (string) $order->id,
    ]);

    expect($service->stockFor($product))->toBe(12);
});

it('writes no stock movements and keeps the status when cancelling packed or already cancelled orders repeatedly', function () {
    $product = Product::factory()->create([
        'sku' => 'ORD-LOCKED-REPEAT',
        'barcode' => '004455667788',
        'sale_price' => 10.00,
    ]);

    $service = app(StockService::class);
    $service->record($product, 10, 'opening', 'manual_adjustment', (string) Str::uuid());

    $cases = [
        [Order::STATUS_PACKED, 'Paketlenmiş sipariş iptal edilemez.'],
        [Order::STATUS_CANCELLED, 'Sipariş zaten iptal edilmiş.'],
    ];

    foreach ($cases as [$status, $expectedError]) {
        $order = Order::factory()->create([
            'external_order_no' => 'MAN-LOCKED-'.$status,
            'external_package_id' => 'MAN-LOCKED-'.$status,
            'status' => $status,
        ]);
        OrderLine::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'barcode' => '004455667788',
            'qty' => 2,
        ]);

        $movementsBefore = StockMovement::count();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($this->user)
                ->from(route('orders.show', $order))
                ->post(route('orders.cancel', $order))
                ->assertRedirect(route('orders.show', $order))
                ->assertSessionHas('error', $expectedError);
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => $status]);
        $this->assertDatabaseCount('stock_movements', $movementsBefore);
        expect($service->stockFor($product))->toBe(10);
    }
});
