<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stok hareketlerinin TEK giriş noktası.
 *
 * Kurallar:
 * - qty tam sayı ve sıfırdan farklıdır.
 * - Aynı (ref_type, ref_id, product_id, reason) ikinci kez gelirse
 *   mevcut kayıt döner, stok değişmez (idempotent).
 * - Aynı anda gelen istekler ürün satırı kilidi + benzersiz indeksle
 *   serialize edilir; çift kayıt oluşmaz.
 */
class StockService
{
    /**
     * @param  Product|int  $product
     * @throws InvalidArgumentException qty sıfırsa veya referans alanları boşsa.
     */
    public function record(Product|int $product, int $qty, string $reason, string $refType, string $refId): StockMovement
    {
        $productId = $product instanceof Product ? $product->id : $product;

        if ($qty === 0) {
            throw new InvalidArgumentException('qty must be a non-zero integer.');
        }

        $reason = trim($reason);
        $refType = trim($refType);
        $refId = trim($refId);

        if ($reason === '' || $refType === '' || $refId === '') {
            throw new InvalidArgumentException('reason, ref_type and ref_id must not be empty.');
        }

        return DB::transaction(function () use ($productId, $qty, $reason, $refType, $refId): StockMovement {
            // Aynı ürün için eşzamanlı istekleri serialize et.
            Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();

            $existing = StockMovement::query()
                ->where('ref_type', $refType)
                ->where('ref_id', $refId)
                ->where('product_id', $productId)
                ->where('reason', $reason)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            try {
                return StockMovement::create([
                    'product_id' => $productId,
                    'qty' => $qty,
                    'reason' => $reason,
                    'ref_type' => $refType,
                    'ref_id' => $refId,
                    'created_at' => now(),
                ]);
            } catch (QueryException $e) {
                // Benzersiz indeks yarışını yakala: kayıt zaten oluşmuşsa onu döndür.
                if ($this->isUniqueViolation($e)) {
                    return StockMovement::query()
                        ->where('ref_type', $refType)
                        ->where('ref_id', $refId)
                        ->where('product_id', $productId)
                        ->where('reason', $reason)
                        ->firstOrFail();
                }

                throw $e;
            }
        });
    }

    /**
     * Ürünün mevcut stoku: SUM(qty). Stok ürün tablosunda tutulmaz.
     *
     * @param  Product|int  $product
     */
    public function stockFor(Product|int $product): int
    {
        $productId = $product instanceof Product ? $product->id : $product;

        return (int) StockMovement::query()
            ->where('product_id', $productId)
            ->sum('qty');
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // PostgreSQL: unique_violation (23505). SQLite: 23000.
        return $e->getCode() === '23505' || str_contains($e->getMessage(), '23505')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
