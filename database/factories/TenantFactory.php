<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Tenant '.Str::ucfirst(fake()->unique()->word());

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 9999),
            'business_type' => 'restaurant',
            'status' => Tenant::STATUS_ACTIVE,
            'timezone' => 'Asia/Jakarta',
            'currency' => 'IDR',
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => Tenant::STATUS_SUSPENDED]);
    }
}
