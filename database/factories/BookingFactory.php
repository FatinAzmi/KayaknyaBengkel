<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Catatan: factory tidak mengubah used_units pada slot. Pengujian yang butuh kuota
 * konsisten mengatur used_units sendiri.
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        return [
            'code' => fn () => 'BK-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'user_id' => User::factory(),
            // Kendaraan otomatis milik pelanggan yang sama.
            'vehicle_id' => fn (array $attributes) => Vehicle::factory()->create(['user_id' => $attributes['user_id']])->id,
            'service_type_id' => ServiceType::factory(),
            'slot_id' => Slot::factory(),
            'status' => BookingStatus::Dibooking,
            'customer_note' => null,
        ];
    }

    public function status(BookingStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
