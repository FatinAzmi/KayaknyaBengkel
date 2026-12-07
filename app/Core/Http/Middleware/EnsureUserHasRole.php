<?php

namespace App\Core\Http\Middleware;

use App\Core\Exceptions\ApiException;
use App\Modules\Auth\Enums\UserRole;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemeriksaan peran (RBAC), dipakai setelah auth:sanctum:
 *   ->middleware(['auth:sanctum', 'role:admin,mekanik'])
 *
 * Deny by default: tanpa daftar peran, semua pengguna ditolak. Nama peran yang salah ketik
 * melempar ValueError (500) sehingga ketahuan saat pengujian, bukan diam-diam membuka akses.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new AuthenticationException();
        }

        $allowed = array_map(fn (string $role) => UserRole::from($role), $roles);

        if (! in_array($user->role, $allowed, true)) {
            throw ApiException::forbidden('Peran Anda tidak diizinkan mengakses sumber daya ini');
        }

        return $next($request);
    }
}
