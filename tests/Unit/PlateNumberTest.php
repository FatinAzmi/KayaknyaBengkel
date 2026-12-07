<?php

namespace Tests\Unit;

use App\Core\Support\PlateNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlateNumberTest extends TestCase
{
    public static function validCases(): array
    {
        return [
            'huruf kecil tanpa spasi' => ['b1234xyz', 'B 1234 XYZ'],
            'spasi berlebih' => ['  B   1234   xyz ', 'B 1234 XYZ'],
            'tanda hubung' => ['B-1234-XYZ', 'B 1234 XYZ'],
            'dua huruf wilayah' => ['AB 12 C', 'AB 12 C'],
            'tanpa huruf belakang' => ['B 1234', 'B 1234'],
            'sudah seragam' => ['D 5678 AB', 'D 5678 AB'],
        ];
    }

    #[DataProvider('validCases')]
    public function test_menyeragamkan_nomor_polisi(string $input, string $expected): void
    {
        $this->assertSame($expected, PlateNumber::normalize($input));
    }

    public function test_masukan_tidak_sesuai_pola_dikembalikan_tanpa_spasi_untuk_ditolak_regex(): void
    {
        $this->assertSame('ABC', PlateNumber::normalize('A B C'));
        $this->assertSame('', PlateNumber::normalize('  '));
        $this->assertDoesNotMatchRegularExpression(
            '/^[A-Z]{1,2} \d{1,4}( [A-Z]{1,3})?$/',
            PlateNumber::normalize('1234 B'),
        );
    }
}
