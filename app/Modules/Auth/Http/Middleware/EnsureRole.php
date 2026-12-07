<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Core\Exceptions\ApiException;
use App\Modules\Auth\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian di rute: ->middleware('role:admin') atau ->middleware('role:admin,mekanik').
 * Harus dipasang setelah auth:sanctum.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            throw new \Illuminate\Auth\AuthenticationException;
        }

        $allowed = array_map(fn (string $r) => UserRole::from($r), $roles);

        if (! in_array($user->role, $allowed, true)) {
            throw ApiException::forbidden('Peran Anda tidak diizinkan mengakses fitur ini');
        }

        return $next($request);
    }
}
