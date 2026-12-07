<?php

namespace App\Modules\Notification\Models;

use App\Models\User;
use App\Modules\Booking\Models\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan notifikasi untuk pengguna (tabel "notifications" pada rancangan).
 * Dinamai UserNotification agar tidak bentrok dengan sistem notifikasi bawaan Laravel.
 */
class UserNotification extends Model
{
    protected $table = 'notifications';

    public $timestamps = false;

    protected $fillable = ['user_id', 'booking_id', 'type', 'title', 'body', 'sent_at', 'read_at'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
