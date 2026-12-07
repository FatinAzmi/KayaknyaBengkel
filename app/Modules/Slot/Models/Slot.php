<?php

namespace App\Modules\Slot\Models;

use App\Modules\Booking\Models\Booking;
use Database\Factories\SlotFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Slot extends Model
{
    /** @use HasFactory<SlotFactory> */
    use HasFactory;

    /**
     * "used_units" sengaja tidak ada di sini: kuota terpakai hanya berubah lewat
     * BookingService (di dalam transaksi dengan penguncian baris), bukan dari request.
     *
     * "slot_date" sengaja tanpa cast tanggal: kolom DATE selalu dibaca dan ditulis sebagai
     * string "Y-m-d", sehingga pencarian per tanggal memakai indeks dan konsisten di semua driver.
     */
    protected $fillable = ['slot_date', 'start_time', 'end_time', 'capacity_units'];

    protected static function newFactory(): SlotFactory
    {
        return SlotFactory::new();
    }

    protected function casts(): array
    {
        return [
            'capacity_units' => 'integer',
            'used_units' => 'integer',
        ];
    }

    /** Sisa kuota = capacity_units - used_units. */
    protected function remainingUnits(): Attribute
    {
        return Attribute::get(fn () => max(0, (int) $this->capacity_units - (int) $this->used_units));
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
