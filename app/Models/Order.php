<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['channel', 'external_order_no', 'external_package_id', 'status', 'customer_name', 'cargo_company', 'cargo_tracking_no', 'raw_json'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_PACKED = 'packed';

    public const STATUS_CANCELLED = 'cancelled';

    public const CHANNEL_MANUAL = 'manual';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_json' => 'array',
        ];
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }
}
