<?php

namespace App\Core\Support;

class PhoneNumber
{
    /**
     * Menyeragamkan nomor HP Indonesia ke bentuk lokal 08xxxxxxxxxx.
     * "+62 812-3456-7890", "6281234567890", dan "81234567890" menjadi "081234567890".
     */
    public static function normalize(string $input): string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        if (str_starts_with($digits, '8')) {
            return '0'.$digits;
        }

        return $digits;
    }
}
