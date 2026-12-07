<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Hanya untuk pengembangan. Jangan dipakai di server produksi.
        $password = env('SEED_PASSWORD', 'password123');

        $users = [
            ['name' => 'Admin Bengkel', 'phone' => '081200000001', 'email' => 'admin@kayaknyabengkel.test', 'role' => UserRole::Admin],
            ['name' => 'Mekanik Budi', 'phone' => '081200000002', 'email' => 'budi@kayaknyabengkel.test', 'role' => UserRole::Mekanik],
            ['name' => 'Mekanik Sari', 'phone' => '081200000003', 'email' => 'sari@kayaknyabengkel.test', 'role' => UserRole::Mekanik],
            ['name' => 'Pelanggan Contoh', 'phone' => '081200000004', 'email' => 'pelanggan@kayaknyabengkel.test', 'role' => UserRole::Pelanggan],
        ];

        foreach ($users as $data) {
            // forceFill karena "role" tidak boleh mass-assignment.
            User::firstOrNew(['phone' => $data['phone']])
                ->forceFill($data + ['password' => $password])
                ->save();
        }
    }
}
