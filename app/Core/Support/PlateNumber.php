<?php

namespace App\Core\Support;

class PlateNumber
{
    /**
     * Menyeragamkan nomor polisi ke bentuk "B 1234 XYZ" agar UNIQUE tidak bisa
     * dilewati dengan variasi spasi atau huruf kecil ("b1234xyz", "B-1234-XYZ").
     * Masukan yang tidak sesuai pola dikembalikan tanpa spasi dan tanda baca
     * supaya ditolak oleh aturan regex pada FormRequest.
     */
    public static function normalize(string $input): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input) ?? '');

        if (preg_match('/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/', $clean, $m) === 1) {
            return trim($m[1].' '.$m[2].' '.$m[3]);
        }

        return $clean;
    }
}
