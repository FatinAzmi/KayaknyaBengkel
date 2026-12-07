<?php

namespace Tests\Unit;

use App\Modules\Auth\Enums\UserRole;
use App\Modules\Booking\Enums\BookingStatus as S;
use PHPUnit\Framework\TestCase;

/** Tabel 15, diuji menyeluruh: seluruh 8 x 8 pasangan status. */
class BookingStatusTransitionTest extends TestCase
{
    /** @return array<string, array{0: S, 1: S, 2: list<UserRole>}> */
    private static function allowed(): array
    {
        $a = UserRole::Admin;
        $m = UserRole::Mekanik;
        $p = UserRole::Pelanggan;

        return [
            [S::Dibooking, S::Diterima, [$a]],
            [S::Dibooking, S::Dibatalkan, [$p, $a]],
            [S::Diterima, S::Diperiksa, [$m, $a]],
            [S::Diperiksa, S::MenungguPersetujuan, [$m, $a]],
            [S::Diperiksa, S::Dikerjakan, [$m, $a]],
            [S::MenungguPersetujuan, S::Dikerjakan, [$m, $a]],
            [S::Dikerjakan, S::Selesai, [$m, $a]],
            [S::Selesai, S::Diambil, [$a]],
        ];
    }

    public function test_hanya_delapan_transisi_yang_diizinkan_dengan_pelaku_yang_tepat(): void
    {
        $allowed = [];
        foreach (self::allowed() as [$from, $to, $roles]) {
            $allowed[$from->value.'>'.$to->value] = $roles;
        }

        $found = 0;
        foreach (S::cases() as $from) {
            foreach (S::cases() as $to) {
                $key = $from->value.'>'.$to->value;

                if (isset($allowed[$key])) {
                    $found++;
                    $this->assertTrue($from->canTransitionTo($to), $key);
                    $this->assertEqualsCanonicalizing($allowed[$key], $from->rolesFor($to), $key);
                } else {
                    $this->assertFalse($from->canTransitionTo($to), "$key seharusnya ditolak");
                    $this->assertSame([], $from->rolesFor($to), $key);
                }
            }
        }

        $this->assertSame(8, $found);
    }

    public function test_status_akhir_tidak_punya_transisi_keluar(): void
    {
        $this->assertSame([], S::Diambil->transitions());
        $this->assertSame([], S::Dibatalkan->transitions());
    }
}
