<?php

namespace Database\Seeders;

use App\Modules\Slot\Models\Slot;
use Illuminate\Database\Seeder;

class SlotSeeder extends Seeder
{
    public function run(): void
    {
        $windows = [['08:00', '10:00'], ['10:00', '12:00'], ['13:00', '15:00'], ['15:00', '17:00']];

        // Contoh slot 7 hari ke depan, kecuali hari Minggu. Kapasitas 4 unit per slot.
        for ($i = 0; $i < 7; $i++) {
            $date = today()->addDays($i);

            if ($date->isSunday()) {
                continue;
            }

            foreach ($windows as [$start, $end]) {
                Slot::firstOrCreate(
                    ['slot_date' => $date->toDateString(), 'start_time' => $start.':00'],
                    ['end_time' => $end.':00', 'capacity_units' => 4],
                );
            }
        }
    }
}
