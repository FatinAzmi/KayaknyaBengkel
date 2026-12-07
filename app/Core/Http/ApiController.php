<?php

namespace App\Core\Http;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Induk semua controller modul. Controller hanya menerima request, memanggil
 * Service, dan mengembalikan respons; aturan bisnis berada di Service.
 */
abstract class ApiController extends Controller
{
    use ApiResponse;

    /** Jumlah data per halaman dari ?per_page=, default 20, maksimum 100. */
    protected function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        return max(1, min((int) $request->query('per_page', $default), $max));
    }
}
