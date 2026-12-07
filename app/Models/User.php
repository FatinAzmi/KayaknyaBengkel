<?php

namespace App\Models;

use App\Modules\Auth\Enums\UserRole;
use App\Modules\Booking\Models\Booking;
use App\Modules\Notification\Models\DeviceToken;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Vehicle\Models\Vehicle;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    /**
     * "role" sengaja tidak ada di sini: peran tidak boleh diisi dari request (OWASP API3).
     * Registrasi pelanggan menetapkan peran secara eksplisit di Service.
     */
    protected $fillable = ['name', 'phone', 'email', 'password'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function isPelanggan(): bool
    {
        return $this->role === UserRole::Pelanggan;
    }

    public function isMekanik(): bool
    {
        return $this->role === UserRole::Mekanik;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** Booking yang dibuat pelanggan ini. */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'user_id');
    }

    /** Booking yang dikerjakan mekanik ini. */
    public function assignedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'mechanic_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }
}
