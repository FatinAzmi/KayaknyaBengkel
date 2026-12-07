<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Matriks hak akses (Tabel 14). Untuk setiap endpoint: tanpa token harus 401, peran yang tidak
 * berhak harus 403, dan peran yang berhak tidak boleh ditolak (bukan 401/403; hasil lain seperti 404 atau 422 wajar
 * karena sengaja memakai data kosong).
 */
class RbacMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{0: string, 1: string, 2: list<string>}> */
    public static function matrix(): array
    {
        $all = ['pelanggan', 'admin', 'mekanik'];

        return [
            ['GET', '/api/v1/auth/me', $all],
            ['POST', '/api/v1/auth/logout', $all],
            ['GET', '/api/v1/services', $all],
            ['POST', '/api/v1/services', ['admin']],
            ['PUT', '/api/v1/services/999999', ['admin']],
            ['GET', '/api/v1/vehicles', ['pelanggan']],
            ['POST', '/api/v1/vehicles', ['pelanggan']],
            ['PUT', '/api/v1/vehicles/999999', ['pelanggan']],
            ['GET', '/api/v1/vehicles/999999/history', ['pelanggan', 'admin']],
            ['GET', '/api/v1/slots', ['pelanggan', 'admin']],
            ['POST', '/api/v1/slots', ['admin']],
            ['PATCH', '/api/v1/slots/999999', ['admin']],
            ['POST', '/api/v1/bookings', ['pelanggan']],
            ['GET', '/api/v1/bookings/me', ['pelanggan']],
            ['GET', '/api/v1/bookings', ['admin', 'mekanik']],
            ['GET', '/api/v1/bookings/999999', $all],
            ['PATCH', '/api/v1/bookings/999999/cancel', ['pelanggan', 'admin']],
            ['PATCH', '/api/v1/bookings/999999/status', ['admin', 'mekanik']],
            ['GET', '/api/v1/reports/daily', ['admin']],
            ['POST', '/api/v1/device-tokens', ['pelanggan']],
            ['GET', '/api/v1/notifications', ['pelanggan']],
            ['PATCH', '/api/v1/notifications/999999/read', ['pelanggan']],
        ];
    }

    public function test_tanpa_token_semua_endpoint_terlindungi_menjawab_401(): void
    {
        foreach (self::matrix() as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertStatus(401, "{$method} {$uri} harus 401 tanpa token")
                ->assertJsonPath('error.code', 'UNAUTHENTICATED');
        }
    }

    public function test_peran_yang_tidak_berhak_ditolak_403_dan_yang_berhak_lolos_gerbang(): void
    {
        $users = [
            'pelanggan' => User::factory()->create(),
            'admin' => User::factory()->admin()->create(),
            'mekanik' => User::factory()->mekanik()->create(),
        ];

        foreach (self::matrix() as [$method, $uri, $allowed]) {
            foreach ($users as $role => $user) {
                Sanctum::actingAs($user);
                $status = $this->json($method, $uri)->getStatusCode();

                if (in_array($role, $allowed, true)) {
                    $this->assertNotContains($status, [401, 403], "{$role} seharusnya boleh {$method} {$uri}, tetapi mendapat {$status}");
                } else {
                    // Rute ber-ID: pengikatan model boleh menjawab 404 lebih dulu daripada pemeriksaan peran; keduanya tidak membuka data.
                    $boleh = str_contains($uri, '999999') ? [403, 404] : [403];
                    $this->assertContains($status, $boleh, "{$role} seharusnya ditolak pada {$method} {$uri}, tetapi mendapat {$status}");
                }
            }
        }
    }
}
