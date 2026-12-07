<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\ServiceHistory;
use Database\Factories\ServiceTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceType extends Model
{
    /** @use HasFactory<ServiceTypeFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slot_units', 'duration_minutes', 'interval_days', 'interval_km', 'is_active',
    ];

    protected static function newFactory(): ServiceTypeFactory
    {
        return ServiceTypeFactory::new();
    }

    protected function casts(): array
    {
        return [
            'slot_units' => 'integer',
            'duration_minutes' => 'integer',
            'interval_days' => 'integer',
            'interval_km' => 'integer',
            'is_active' => 'boolean',
        ];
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
