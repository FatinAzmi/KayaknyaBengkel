<?php

namespace App\Modules\Notification\Contracts;

/**
 * Batas antara aplikasi dan layanan push. Mengganti FCM dengan mekanisme lain cukup dengan
 * membuat kelas baru yang mengimplementasikan antarmuka ini lalu mendaftarkannya di AppServiceProvider.
 */
interface PushSender
{
    /**
     * @param  list<string>  $tokens
     * @param  array<string, scalar>  $data
     * @return list<string> token yang ditolak layanan (tidak valid atau sudah tidak terdaftar), untuk dihapus
     */
    public function send(array $tokens, string $title, string $body, array $data = []): array;
}
