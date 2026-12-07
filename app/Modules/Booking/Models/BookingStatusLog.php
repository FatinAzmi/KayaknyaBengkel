<?php

namespace App\Modules\Booking\Models;

use App\Models\User;
use App\Modules\Booking\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingStatusLog extends Model
{
    // Jejak audit: hanya created_at, tidak pernah diubah setelah dibuat.
    public const UPDATED_AT = null;

    protected $fillable = ['booking_id', 'status', 'changed_by', 'note'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** NULL berarti perubahan dilakukan oleh Sistem. */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
