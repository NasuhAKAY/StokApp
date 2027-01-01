<?php

use App\Services\StockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Eşzamanlılık testi için ayrı bir PHP sürecinde hareketi StockService
// üzerinden ekler; dış işlem commit'i geciktirir (StockService'in iç
// transaction'ı savepoint olur) ve çıkmadan önce bir işaret dosyası
// bırakır (ana süreç bunu görüp record() çağırabilir).
// Kullanım: php tests/Support/seed_stock_movement.php <product_id> <ref_id> <qty> <reason> <delay_seconds> <marker_path>
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';

$app->make(Kernel::class)->bootstrap();

[, $productId, $refId, $qty, $reason, $delay, $markerPath] = $argv;

DB::beginTransaction();

$app->make(StockService::class)->record(
    (int) $productId,
    (int) $qty,
    $reason,
    'manual_adjustment',
    $refId,
);

file_put_contents($markerPath, 'inserted');

sleep((int) $delay);

DB::commit();

echo "seeded\n";
