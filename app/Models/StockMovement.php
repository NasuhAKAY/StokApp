<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['product_id', 'qty', 'reason', 'ref_type', 'ref_id'])]
class StockMovement extends Model
{
    /** Güncellenmez, silinmez: yalnızca created_at tutulur. */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Kayıtlar güncellenemez (PostgreSQL trigger'ı da zorlar).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $options
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new LogicException('Stock movements are immutable.');
    }

    /**
     * Kayıtlar silinemez (PostgreSQL trigger'ı da zorlar).
     */
    public function delete(): bool|null
    {
        return false;
    }
}
