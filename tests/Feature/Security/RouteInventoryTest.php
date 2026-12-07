<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Inventaris rute (OWASP API9: pengelolaan aset). Gagal bila ada endpoint baru yang belum terdaftar di sini
 * atau endpoint non-publik yang lupa dilindungi, sehingga penambahan rute tanpa tinjauan keamanan akan ketahuan.
 */
class RouteInventoryTest extends TestCase
{
    private const EXPECTED = [
        'GET api/v1/ping',
        'POST api/v1/auth/register',
        'POST api/v1/auth/login',
        'GET api/v1/auth/me',
        'POST api/v1/auth/logout',
        'GET api/v1/vehicles',
        'POST api/v1/vehicles',
        'PUT api/v1/vehicles/{vehicle}',
        'GET api/v1/vehicles/{vehicle}/history',
        'GET api/v1/services',
        'POST api/v1/services',
        'PUT api/v1/services/{service}',
        'GET api/v1/slots',
        'POST api/v1/slots',
        'PATCH api/v1/slots/{slot}',
        'POST api/v1/bookings',
        'GET api/v1/bookings/me',
        'GET api/v1/bookings',
        'GET api/v1/bookings/{booking}',
        'PATCH api/v1/bookings/{booking}/cancel',
        'PATCH api/v1/bookings/{booking}/status',
        'GET api/v1/reports/daily',
        'POST api/v1/device-tokens',
        'GET api/v1/notifications',
        'PATCH api/v1/notifications/{notification}/read',
    ];

    private const PUBLIC = ['GET api/v1/ping', 'POST api/v1/auth/register', 'POST api/v1/auth/login'];

    /** Rute terautentikasi yang sengaja terbuka bagi semua peran. */
    private const ANY_ROLE = ['GET api/v1/auth/me', 'POST api/v1/auth/logout', 'GET api/v1/services'];

    /** @return array<string, Route> */
    private function apiRoutes(): array
    {
        $out = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $out["{$method} {$route->uri()}"] = $route;
            }
        }

        return $out;
    }

    public function test_daftar_rute_api_sesuai_inventaris(): void
    {
        $actual = array_keys($this->apiRoutes());
        sort($actual);
        $expected = self::EXPECTED;
        sort($expected);

        $this->assertSame($expected, $actual, 'Rute API berubah: tinjau keamanannya lalu perbarui inventaris ini.');
    }

    public function test_semua_rute_non_publik_memakai_autentikasi_sanctum(): void
    {
        foreach ($this->apiRoutes() as $key => $route) {
            if (in_array($key, self::PUBLIC, true)) {
                continue;
            }
            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), "{$key} tidak dilindungi auth:sanctum");
        }
    }

    public function test_rute_tanpa_pembatasan_peran_hanya_yang_disengaja(): void
    {
        foreach ($this->apiRoutes() as $key => $route) {
            if (in_array($key, self::PUBLIC, true) || in_array($key, self::ANY_ROLE, true)) {
                continue;
            }
            $hasRole = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'role:'));
            $this->assertTrue($hasRole, "{$key} tidak memiliki middleware role (deny by default dilanggar)");
        }
    }

    public function test_login_dibatasi_laju(): void
    {
        $this->assertContains('throttle:login', $this->apiRoutes()['POST api/v1/auth/login']->gatherMiddleware());
    }
}
