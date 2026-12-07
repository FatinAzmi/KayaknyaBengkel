<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Notification\Models\DeviceToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class DeviceTokenService
{
    /**
     * E18. Satu token milik satu pengguna: bila perangkat berpindah akun, token berpindah ke akun
     * terbaru sehingga notifikasi tidak bocor ke pengguna sebelumnya. Baris lama dihapus dan dibuat
     * ulang agar urutan id mencerminkan pendaftaran terbaru, lalu yang melebihi batas dipangkas.
     */
    public function register(User $user, string $token, string $platform): DeviceToken
    {
        try {
            $device = DB::transaction(function () use ($user, $token, $platform) {
                DeviceToken::query()->where('token', $token)->delete();

                return DeviceToken::create(['user_id' => $user->id, 'token' => $token, 'platform' => $platform]);
            });
        } catch (UniqueConstraintViolationException) {
            // Pendaftaran token yang sama bersamaan: yang lain menang, hasilnya setara.
            $device = DeviceToken::query()->where('token', $token)->firstOrFail();
        }

        $this->prune($user);

        return $device;
    }

    private function prune(User $user): void
    {
        $keep = DeviceToken::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit((int) config('kayaknya.max_device_tokens'))
            ->pluck('id');

        DeviceToken::query()->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
    }
}
