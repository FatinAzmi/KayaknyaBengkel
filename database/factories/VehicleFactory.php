<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plate_number' => strtoupper(fake()->unique()->bothify('B #### ???')),
            'type' => 'motor',
            'brand_model' => 'Honda Beat',
            'year' => 2020,
            'current_km' => 12000,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
