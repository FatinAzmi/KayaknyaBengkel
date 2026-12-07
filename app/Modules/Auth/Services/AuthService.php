<?php

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\ApiException;
use App\Core\Support\PhoneNumber;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    private static ?string $dummyHash = null;

    /**
     * Registrasi selalu menghasilkan pelanggan. Peran diisi di sini, bukan dari request.
     *
     * @param  array{name: string, phone: string, email?: ?string, password: string}  $data
     */
    public function register(array $data): User
    {
        $user = new User();
        $user->fill($data);
        $user->role = UserRole::Pelanggan;
        $user->save();

        return $user;
    }

    /**
     * @return array{user: User, token: string, expires_at: CarbonInterface}
     *
     * @throws ApiException bila akun atau password salah (pesan sengaja umum)
     */
    public function login(string $login, string $password, ?string $deviceName = null): array
    {
        $user = $this->findByLogin($login);

        // Hash tetap diperiksa walau akun tidak ada, agar waktu respons tidak membocorkan
        // apakah nomor HP atau email terdaftar.
        $passwordValid = Hash::check($password, $user?->password ?? $this->dummyHash());

        if ($user === null || ! $passwordValid) {
            throw ApiException::invalidCredentials();
        }

        $expiresAt = now()->addDays(config('kayaknya.token_ttl_days'));
        $token = $user->createToken($deviceName ?: 'mobile', ['*'], $expiresAt);

        return [
            'user' => $user,
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt,
        ];
    }

    /** Mencabut token yang sedang dipakai (perangkat lain tetap login). */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return User::where('email', mb_strtolower($login))->first();
        }

        return User::where('phone', PhoneNumber::normalize($login))->first();
    }

    private function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(32));
    }
}
