<?php

// Eşzamanlılık testi için ayrı bir PHP sürecinde, StockService'i bypass
// ederek hareketi doğrudan ekler, commit'i geciktirir ve çıkmadan önce
// bir işaret dosyası bırakır (ana süreç bunu görüp record() çağırabilir).
// Kullanım: php tests/Support/seed_stock_movement.php <product_id> <ref_id> <qty> <reason> <delay_seconds> <marker_path>
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $productId, $refId, $qty, $reason, $delay, $markerPath] = $argv;

Illuminate\Support\Facades\DB::beginTransaction();

Illuminate\Support\Facades\DB::table('stock_movements')->insert([
    'product_id' => (int) $productId,
    'qty' => (int) $qty,
    'reason' => $reason,
    'ref_type' => 'manual_adjustment',
    'ref_id' => $refId,
    'created_at' => now(),
]);

file_put_contents($markerPath, 'inserted');

sleep((int) $delay);

Illuminate\Support\Facades\DB::commit();

echo "seeded\n";
