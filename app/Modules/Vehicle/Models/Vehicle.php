<?php

namespace App\Modules\Vehicle\Models;

use App\Models\User;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\ServiceHistory;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /** Jenis kendaraan yang diterima API. */
    public const TYPES = ['motor', 'mobil'];

    // user_id diisi dari pengguna yang login di Service, bukan dari request.
    protected $fillable = ['user_id', 'plate_number', 'type', 'brand_model', 'year', 'current_km'];

    protected static function newFactory(): VehicleFactory
    {
        return VehicleFactory::new();
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'current_km' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function serviceHistories(): HasMany
    {
        return $this->hasMany(ServiceHistory::class);
    }
}
