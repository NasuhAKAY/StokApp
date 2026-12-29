<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => 'SKU-'.Str::upper(Str::random(8)),
            // Barkod metin: baştaki sıfırlar korunur.
            'barcode' => '00'.fake()->unique()->numerify('##########'),
            'name' => fake()->words(2, true),
            'image_url' => null,
            'sale_price' => fake()->randomFloat(2, 1, 999),
        ];
    }
}
