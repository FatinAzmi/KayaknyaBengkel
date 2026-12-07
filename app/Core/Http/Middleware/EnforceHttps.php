<?php

namespace App\Core\Http\Middleware;

use App\Core\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * KNF-02: seluruh lalu lintas memakai HTTPS. Aktif bila REQUIRE_HTTPS=true (produksi).
 * Permintaan HTTP ditolak, bukan dialihkan, karena pengalihan menghilangkan body POST dan
 * membuat token sempat terkirim tanpa enkripsi.
 */
class EnforceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('kayaknya.require_https') && ! $request->secure()) {
            throw ApiException::forbidden('Gunakan koneksi HTTPS untuk mengakses API ini');
        }

        return $next($request);
    }
}
