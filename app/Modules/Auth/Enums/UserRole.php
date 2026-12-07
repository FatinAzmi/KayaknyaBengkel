<?php

namespace App\Modules\Auth\Enums;

enum UserRole: string
{
    case Pelanggan = 'pelanggan';
    case Admin = 'admin';
    case Mekanik = 'mekanik';
}
