<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->service = app(StockService::class);
});

it('keeps the outer transaction usable when a duplicate is recorded inside it', function () {
    $product = Product::factory()->create();
    $refId = (string) Str::uuid();

    $first = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', $refId);

    DB::transaction(function () use ($product, $refId, $first) {
        $duplicate = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', $refId);

        expect($duplicate->id)->toBe($first->id);

        // Mükerrer kayıt sonrası aynı dış işlemde iş devam edebilmeli.
        $this->service->record($product, 5, 'stock_in', 'manual_adjustment', (string) Str::uuid());

        expect(DB::table('products')->where('id', $product->id)->exists())->toBeTrue();
    });

    expect($this->service->stockFor($product))->toBe(15)
        ->and(StockMovement::count())->toBe(2);
});

it('recovers from a unique-violation race inside an outer transaction', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Bu test PostgreSQL benzersizlik yarışını zorlar.');
    }

    $product = Product::factory()->create();

    // RefreshDatabase işlemesi içinde ürün satırı commit edilmemiş olur;
    // ayrı süreç onu göremez. Önce commit edip sonunda TRUNCATE ile temizliyoruz.
    DB::commit();

    $refId = (string) Str::uuid();
    $marker = storage_path('framework/testing/seed-'.$refId);

    $env = [];
    foreach (getenv() as $key => $value) {
        if (is_string($value)) {
            $env[$key] = $value;
        }
    }

    $seed = new \Symfony\Component\Process\Process(
        [PHP_BINARY, base_path('tests/Support/seed_stock_movement.php'), (string) $product->id, $refId, '10', 'stock_in', '3', $marker],
        null,
        $env,
    );

    try {
        $seed->start();

        // Seed'in satırı ekleyip commit'i geciktirmesini bekle; sonra aynı
        // referansla record() çağır. Ana insert benzersizlik ihlali verir,
        // service savepoint'e geri sarılıp kazanan satırı döndürmeli ve
        // dış transaction bozulmadan devam etmeli.
        $deadline = microtime(true) + 15;
        while (! file_exists($marker) && microtime(true) < $deadline) {
            usleep(100_000);
        }

        expect(file_exists($marker))->toBeTrue('Seed süreci satırı ekleyemedi: '.$seed->getErrorOutput());

        $result = null;

        DB::transaction(function () use ($product, $refId, &$result) {
            $result = $this->service->record($product, 10, 'stock_in', 'manual_adjustment', $refId);

            $this->service->record($product, 5, 'stock_in', 'manual_adjustment', (string) Str::uuid());

            expect(DB::table('products')->where('id', $product->id)->exists())->toBeTrue();
        });

        $seed->wait();

        expect($seed->isSuccessful())->toBeTrue($seed->getErrorOutput())
            ->and($result)->not->toBeNull()
            ->and($result->qty)->toBe(10)
            ->and(StockMovement::count())->toBe(2)
            ->and($this->service->stockFor($product))->toBe(15);
    } finally {
        if (file_exists($marker)) {
            @unlink($marker);
        }

        // Satır trigger'ları TRUNCATE'te ateşlenmez; veritabanını temiz bırak.
        DB::statement('TRUNCATE stock_movements, products, users RESTART IDENTITY CASCADE');
        // tearDown'ın rollback'ını normal hale getir.
        DB::beginTransaction();
    }
});
