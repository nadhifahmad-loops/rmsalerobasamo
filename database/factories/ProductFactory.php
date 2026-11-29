<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->requireId(),
            'category_id' => Category::factory(),
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'unit' => 'porsi',
            'is_active' => true,
            'is_available' => true,
        ];
    }

    /**
     * Indicate that the product is deactivated in the master data.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the product is sold out.
     */
    public function unavailable(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_available' => false,
        ]);
    }
}
