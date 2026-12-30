<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Elle siparişte external_package_id, external_order_no ile aynıdır.
        $externalOrderNo = 'MAN-'.Str::upper(Str::random(8));

        return [
            'channel' => Order::CHANNEL_MANUAL,
            'external_order_no' => $externalOrderNo,
            'external_package_id' => $externalOrderNo,
            'status' => Order::STATUS_OPEN,
            'customer_name' => fake()->name(),
            'cargo_company' => fake()->randomElement(['Yurtiçi Kargo', 'MNG Kargo', 'Aras Kargo', null]),
            'cargo_tracking_no' => fake()->numerify('##########'),
            'raw_json' => null,
        ];
    }
}
