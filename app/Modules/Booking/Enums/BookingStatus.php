<?php

namespace App\Modules\Booking\Enums;

use App\Modules\Auth\Enums\UserRole;

enum BookingStatus: string
{
    case Dibooking = 'dibooking';
    case Diterima = 'diterima';
    case Diperiksa = 'diperiksa';
    case MenungguPersetujuan = 'menunggu_persetujuan';
    case Dikerjakan = 'dikerjakan';
    case Selesai = 'selesai';
    case Diambil = 'diambil';
    case Dibatalkan = 'dibatalkan';

    /** Teks yang ditampilkan ke pengguna, misalnya pada notifikasi. */
    public function label(): string
    {
        return match ($this) {
            self::Dibooking => 'Dibooking',
            self::Diterima => 'Diterima',
            self::Diperiksa => 'Diperiksa',
            self::MenungguPersetujuan => 'Menunggu persetujuan',
            self::Dikerjakan => 'Dikerjakan',
            self::Selesai => 'Selesai',
            self::Diambil => 'Diambil',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /**
     * Tabel 15 (Aturan transisi status booking): status tujuan => peran yang boleh melakukannya.
     * Sistem (scheduler) membatalkan no-show tanpa melewati E15, jadi tidak tercantum di sini.
     * Pasangan yang tidak ada di sini ditolak dengan 409.
     *
     * @return array<string, list<UserRole>>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Dibooking => [
                self::Diterima->value => [UserRole::Admin],
                self::Dibatalkan->value => [UserRole::Pelanggan, UserRole::Admin],
            ],
            self::Diterima => [
                self::Diperiksa->value => [UserRole::Mekanik, UserRole::Admin],
            ],
            self::Diperiksa => [
                self::MenungguPersetujuan->value => [UserRole::Mekanik, UserRole::Admin],
                self::Dikerjakan->value => [UserRole::Mekanik, UserRole::Admin],
            ],
            self::MenungguPersetujuan => [
                self::Dikerjakan->value => [UserRole::Mekanik, UserRole::Admin],
            ],
            self::Dikerjakan => [
                self::Selesai->value => [UserRole::Mekanik, UserRole::Admin],
            ],
            self::Selesai => [
                self::Diambil->value => [UserRole::Admin],
            ],
            self::Diambil, self::Dibatalkan => [],
        };
    }

    /** Apakah transisi ke status tujuan ada di Tabel 15 (tanpa melihat pelaku). */
    public function canTransitionTo(self $target): bool
    {
        return array_key_exists($target->value, $this->transitions());
    }

    /**
     * Peran yang boleh melakukan transisi ke status tujuan; array kosong bila transisi tidak ada.
     *
     * @return list<UserRole>
     */
    public function rolesFor(self $target): array
    {
        return $this->transitions()[$target->value] ?? [];
    }

    /**
     * Status saat kendaraan sedang ditangani di bengkel ("booking aktif" bagi mekanik).
     *
     * @return list<self>
     */
    public static function working(): array
    {
        return [self::Diterima, self::Diperiksa, self::MenungguPersetujuan, self::Dikerjakan];
    }

    /**
     * Status yang dihitung sebagai "booking aktif" pada batas per pelanggan (OWASP API6).
     * Selesai, Diambil, dan Dibatalkan tidak dihitung.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Dibooking, ...self::working()];
    }

    /**
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function values(array $statuses): array
    {
        return array_map(fn (self $status) => $status->value, $statuses);
    }
}
