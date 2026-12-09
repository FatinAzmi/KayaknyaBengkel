<?php

use App\Core\Exceptions\ApiExceptionHandler;
use App\Core\Http\Middleware\EnforceHttps;
use App\Core\Http\Middleware\EnsureUserHasRole;
use App\Core\Http\Middleware\LimitRequestSize;
use App\Core\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Batas 60 request per menit per pengguna (limiter "api" ada di AppServiceProvider).
        $middleware->throttleApi();

        // API murni: pengguna belum login tidak dialihkan ke halaman login, cukup 401 JSON.
        $middleware->redirectGuestsTo(fn () => null);

        // Pengerasan API (OWASP API4 dan API8): HTTPS wajib di produksi, ukuran body dibatasi, header keamanan.
        $middleware->api(prepend: [EnforceHttps::class, LimitRequestSize::class], append: [SecurityHeaders::class]);

        // Di belakang proxy platform (Railway, Render, dll.) koneksi HTTPS berakhir di proxy.
        // TRUSTED_PROXIES=* membuat Laravel mempercayai header X-Forwarded-* sehingga REQUIRE_HTTPS bekerja benar.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));

        // Pemeriksaan peran pada rute: ->middleware('role:admin,mekanik')
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ApiExceptionHandler::register($exceptions);
    })->create();
