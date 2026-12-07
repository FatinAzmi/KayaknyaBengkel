<?php

namespace App\Modules\Booking\Models;

use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'booking_id', 'vehicle_id', 'service_type_id', 'service_date', 'odometer_km',
        'notes', 'next_due_date', 'next_due_km', 'reminder_sent_at',
    ];

    /**
     * Kolom DATE sengaja tanpa cast tanggal: nilainya string 'Y-m-d' (konsisten di MySQL dan SQLite,
     * dan tetap ramah indeks saat scheduler mencari next_due_date).
     */
    protected function casts(): array
    {
        return [
            'odometer_km' => 'integer',
            'next_due_km' => 'integer',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }
}
