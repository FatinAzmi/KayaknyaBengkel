<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceType>
 */
class ServiceTypeFactory extends Factory
{
    protected $model = ServiceType::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'slot_units' => 1,
            'duration_minutes' => 30,
            'interval_days' => 90,
            'interval_km' => 5000,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
