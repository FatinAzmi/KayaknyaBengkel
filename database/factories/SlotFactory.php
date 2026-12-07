<?php

namespace Database\Factories;

use App\Modules\Slot\Models\Slot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Slot>
 */
class SlotFactory extends Factory
{
    protected $model = Slot::class;

    public function definition(): array
    {
        return [
            'slot_date' => today()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'capacity_units' => 4,
            'used_units' => 0,
        ];
    }
}
