<?php

namespace Tests\Feature\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Format galat selaras dengan klien Flutter: message dan errors di tingkat atas, error.code tetap ada. */
class ErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_422_memuat_message_errors_dan_error_details(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [])->assertStatus(422);

        $res->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data yang dikirim tidak valid')
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['errors' => ['name', 'phone', 'password'], 'error' => ['details' => ['name']]]);

        $this->assertIsArray($res->json('errors.name'));
        $this->assertSame($res->json('errors'), $res->json('error.details'));
    }

    public function test_galat_lain_memuat_message_tanpa_errors(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Silakan login terlebih dahulu')
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonMissingPath('errors');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/reports/daily?date=2026-12-10')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN')
            ->assertJsonStructure(['message']);

        $this->getJson('/api/v1/tidak-ada')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_409_memuat_message_dan_detail_transisi(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $booking = \App\Modules\Booking\Models\Booking::factory()->create();

        $this->patchJson("/api/v1/bookings/{$booking->id}/status", ['status' => 'selesai'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INVALID_STATUS_TRANSITION')
            ->assertJsonStructure(['message', 'error' => ['details' => ['from', 'to']]])
            ->assertJsonMissingPath('errors');
    }
}
