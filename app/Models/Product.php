<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Fillable(['sku', 'barcode', 'name', 'image_url', 'sale_price'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_price' => 'decimal:2',
        ];
    }

    /**
     * Ürünün stok hareketi var mı?
     *
     * stock_movements tablosu 1. aşamanın stok hareketleri görevinde
     * eklenecek; tablo yokken silme serbesttir, tablo gelince koruma
     * otomatik olarak devreye girer. Stok, ürün tablosunda değil
     * SUM(stock_movements.qty) ile hesaplanır.
     */
    public function hasStockMovements(): bool
    {
        if (! Schema::hasTable('stock_movements')) {
            return false;
        }

        return DB::table('stock_movements')
            ->where('product_id', $this->id)
            ->exists();
    }

    /**
     * Hareketi olan ürün silinemez.
     */
    public function delete(): bool|null
    {
        if ($this->hasStockMovements()) {
            return false;
        }

        return parent::delete();
    }
}
