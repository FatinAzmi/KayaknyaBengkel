<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\ServiceType;
use Illuminate\Database\Seeder;

class ServiceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['name' => 'Ganti Oli', 'slot_units' => 1, 'duration_minutes' => 30, 'interval_days' => 90, 'interval_km' => 5000],
            ['name' => 'Servis Berkala', 'slot_units' => 2, 'duration_minutes' => 90, 'interval_days' => 180, 'interval_km' => 10000],
            ['name' => 'Tune Up', 'slot_units' => 2, 'duration_minutes' => 120, 'interval_days' => 180, 'interval_km' => 10000],
            ['name' => 'Servis Rem', 'slot_units' => 1, 'duration_minutes' => 60, 'interval_days' => 365, 'interval_km' => 20000],
            ['name' => 'Servis AC', 'slot_units' => 2, 'duration_minutes' => 90, 'interval_days' => 180, 'interval_km' => null],
        ];

        foreach ($items as $item) {
            ServiceType::firstOrCreate(['name' => $item['name']], $item + ['is_active' => true]);
        }
    }
}
