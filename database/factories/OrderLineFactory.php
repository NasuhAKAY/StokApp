<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderLine>
 */
class OrderLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            // Barkod metin: baştaki sıfırlar korunur.
            'barcode' => '00'.fake()->unique()->numerify('##########'),
            'qty' => fake()->numberBetween(1, 10),
            'unit_price' => fake()->randomFloat(2, 1, 999),
            'scanned_qty' => 0,
        ];
    }
}
