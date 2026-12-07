<?php

namespace App\Modules\Booking\Models;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use App\Modules\Catalog\Models\ServiceType;
use App\Modules\Slot\Models\Slot;
use App\Modules\Vehicle\Models\Vehicle;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * "status", "mechanic_id", dan "cancel_reason" sengaja tidak ada di sini; ketiganya
     * diubah lewat Service dengan penugasan eksplisit (OWASP API3). Jangan pernah
     * memanggil create() atau update() dengan $request->all(); pakai validated().
     */
    protected $fillable = [
        'code', 'user_id', 'vehicle_id', 'service_type_id', 'slot_id', 'customer_note', 'odometer_km',
    ];

    protected $attributes = [
        'status' => 'dibooking',
    ];

    protected static function newFactory(): BookingFactory
    {
        return BookingFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'odometer_km' => 'integer',
        ];
    }

    /** Pelanggan pembuat booking. */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(Slot::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(BookingStatusLog::class);
    }

    public function serviceHistory(): HasOne
    {
        return $this->hasOne(ServiceHistory::class);
    }
}
