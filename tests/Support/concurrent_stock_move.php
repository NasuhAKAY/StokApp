<?php

// Eşzamanlı istek testi için ayrı bir PHP sürecinde StockService çağrısı yapar.
// Kullanım: php tests/Support/concurrent_stock_move.php <product_id> <ref_id> <qty> <reason>
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $productId, $refId, $qty, $reason] = $argv;

$movement = $app->make(App\Services\StockService::class)
    ->record((int) $productId, (int) $qty, $reason, 'concurrency_test', $refId);

echo $movement->id."\n";
