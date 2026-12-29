<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = app(StockService::class);
});

it('records stock movements and computes stock as SUM(qty)', function () {
    $product = Product::factory()->create();

    $this->service->record($product, 10, 'stock_in', 'manual_adjustment', (string) Str::uuid());
    $this->service->record($product, -3, 'stock_out', 'manual_adjustment', (string) Str::uuid());
    $this->service->record($product, 5, 'stock_in', 'manual_adjustment', (string) Str::uuid());

    expect($this->service->stockFor($product))->toBe(12)
        ->and($product->fresh()->stock())->toBe(12)
        ->and(StockMovement::count())->toBe(3);
});

it('rejects a zero quantity in the service', function () {
    $product = Product::factory()->create();

    expect(fn () => $this->service->record($product, 0, 'stock_in', 'manual_adjustment', (string) Str::uuid()))
        ->toThrow(InvalidArgumentException::class);

    $this->assertDatabaseCount('stock_movements', 0);
});

it('rejects a zero quantity at the database level', function () {
    $product = Product::factory()->create();

    // DB::transaction ile savepoint'e sar: hatalı sorgu dış işlemeyi bozmasın.
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->insert([
        'product_id' => $product->id,
        'qty' => 0,
        'reason' => 'stock_in',
        'ref_type' => 'manual_adjustment',
        'ref_id' => (string) Str::uuid(),
        'created_at' => now(),
    ])))->toThrow(QueryException::class);
});

it('does not change stock when the same reference arrives twice', function () {
    $product = Product::factory()->create();
    $refId = (string) Str::uuid();

    $first = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', $refId);
    $second = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', $refId);

    expect($second->id)->toBe($first->id)
        ->and($this->service->stockFor($product))->toBe(10)
        ->and(StockMovement::count())->toBe(1);
});

it('creates a new movement for the same ref_id with a different reason or product', function () {
    $firstProduct = Product::factory()->create();
    $secondProduct = Product::factory()->create();
    $refId = (string) Str::uuid();

    $this->service->record($firstProduct, 10, 'stock_in', 'manual_adjustment', $refId);
    $this->service->record($firstProduct, 4, 'stock_out', 'manual_adjustment', $refId);
    $this->service->record($secondProduct, 7, 'stock_in', 'manual_adjustment', $refId);

    expect(StockMovement::count())->toBe(3)
        ->and($this->service->stockFor($firstProduct))->toBe(14)
        ->and($this->service->stockFor($secondProduct))->toBe(7);
});

it('prevents updating a stock movement through the model and the database', function () {
    $product = Product::factory()->create();

    $movement = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', (string) Str::uuid());

    expect(fn () => $movement->update(['qty' => 99]))->toThrow(LogicException::class);

    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $movement->id)->update(['qty' => 99])))
        ->toThrow(QueryException::class);

    expect($movement->fresh()->qty)->toBe(10);
});

it('prevents deleting a stock movement through the model and the database', function () {
    $product = Product::factory()->create();

    $movement = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', (string) Str::uuid());

    expect($movement->delete())->toBeFalse();

    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $movement->id)->delete()))
        ->toThrow(QueryException::class);

    $this->assertDatabaseHas('stock_movements', ['id' => $movement->id]);
});

it('restricts deleting a product that has stock movements at the database level', function () {
    $product = Product::factory()->create();

    $this->service->record($product, 10, 'stock_in', 'manual_adjustment', (string) Str::uuid());

    expect(fn () => DB::transaction(fn () => DB::table('products')->where('id', $product->id)->delete()))
        ->toThrow(QueryException::class);

    $this->assertDatabaseHas('products', ['id' => $product->id]);
});

it('keeps the stock_movements schema as specified', function () {
    expect(Schema::hasTable('stock_movements'))->toBeTrue()
        ->and(Schema::hasColumns('stock_movements', ['id', 'product_id', 'qty', 'reason', 'ref_type', 'ref_id', 'created_at']))->toBeTrue()
        ->and(Schema::hasColumn('stock_movements', 'updated_at'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'stock'))->toBeFalse()
        ->and(Schema::hasColumn('products', 'quantity'))->toBeFalse();
});

it('requires authentication for stock adjustments', function () {
    $product = Product::factory()->create();

    $this->post(route('products.stock-adjustments.store', $product), [
        'type' => 'stock_in',
        'quantity' => 5,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect(route('login'));
});

it('records a stock entry and an exit from the edit screen', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), [
            'type' => 'stock_in',
            'quantity' => 10,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHas('success');

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), [
            'type' => 'stock_out',
            'quantity' => 3,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHas('success');

    expect($product->fresh()->stock())->toBe(7);

    $this->actingAs($this->user)
        ->get(route('products.edit', $product))
        ->assertOk()
        ->assertSee('Mevcut stok')
        ->assertSee('Hareket Geçmişi')
        ->assertSee('+10')
        ->assertSee('-3');
});

it('does not create a second movement for a double submit with the same idempotency key', function () {
    $product = Product::factory()->create();
    $key = (string) Str::uuid();
    $payload = ['type' => 'stock_in', 'quantity' => 5, 'idempotency_key' => $key];

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), $payload)
        ->assertRedirect(route('products.edit', $product));

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), $payload)
        ->assertRedirect(route('products.edit', $product));

    expect(StockMovement::count())->toBe(1)
        ->and($product->fresh()->stock())->toBe(5);
});

it('creates separate movements for separate operations with their own idempotency keys', function () {
    $product = Product::factory()->create();

    foreach ([1, 2] as $i) {
        $this->actingAs($this->user)
            ->post(route('products.stock-adjustments.store', $product), [
                'type' => 'stock_in',
                'quantity' => 5,
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('products.edit', $product));
    }

    expect(StockMovement::count())->toBe(2)
        ->and($product->fresh()->stock())->toBe(10);
});

it('validates stock adjustments and creates no movement on failure', function () {
    $product = Product::factory()->create();

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), [
            'type' => 'stock_in',
            'quantity' => 0,
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertSessionHasErrors('quantity', null, 'stock');

    $this->actingAs($this->user)
        ->post(route('products.stock-adjustments.store', $product), [
            'type' => 'unknown',
            'quantity' => 5,
            'idempotency_key' => 'not-a-uuid',
        ])
        ->assertSessionHasErrors(['type', 'idempotency_key'], null, 'stock');

    $this->assertDatabaseCount('stock_movements', 0);
});

it('creates only one movement when the same reference arrives from two concurrent processes', function () {
    $product = Product::factory()->create();

    // RefreshDatabase işlemesi içinde ürün satırı commit edilmemiş olur;
    // ayrı süreçler onu göremez/kilitleyemez. Bu testte önce commit edip
    // sonunda TRUNCATE ile temizliyoruz (diğer testlerin izolasyonu bozulmasın).
    DB::commit();

    try {
        $refId = (string) Str::uuid();
        $script = base_path('tests/Support/concurrent_stock_move.php');

        $env = [];
        foreach (getenv() as $key => $value) {
            if (is_string($value)) {
                $env[$key] = $value;
            }
        }

        $makeProcess = function () use ($script, $product, $refId, $env): Process {
            return new Process(
                [PHP_BINARY, $script, (string) $product->id, $refId, '10', 'stock_in'],
                null,
                $env,
            );
        };

        $first = $makeProcess();
        $second = $makeProcess();

        $first->start();
        $second->start();

        $first->wait();
        $second->wait();

        expect($first->isSuccessful())->toBeTrue($first->getErrorOutput())
            ->and($second->isSuccessful())->toBeTrue($second->getErrorOutput())
            ->and(StockMovement::count())->toBe(1)
            ->and($this->service->stockFor($product))->toBe(10);
    } finally {
        // Satır trigger'ları TRUNCATE'te ateşlenmez; veritabanını temiz bırak.
        DB::statement('TRUNCATE stock_movements, products, users RESTART IDENTITY CASCADE');
        // tearDown'ın rollback'ını normal hale getir.
        DB::beginTransaction();
    }
});
