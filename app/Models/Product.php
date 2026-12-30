<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /**
     * Ürünün stok hareketi var mı? FK RESTRICT de aynı korumayı veritabanında zorlar.
     */
    public function hasStockMovements(): bool
    {
        return $this->stockMovements()->exists();
    }

    /**
     * Mevcut stok: SUM(stock_movements.qty). Stok ürün tablosunda tutulmaz.
     */
    public function stock(): int
    {
        return (int) $this->stockMovements()->sum('qty');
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
