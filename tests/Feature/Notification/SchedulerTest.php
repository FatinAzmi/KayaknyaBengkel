<?php

namespace Tests\Feature\Notification;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    public function test_tugas_terjadwal_terdaftar(): void
    {
        Artisan::call('schedule:list', ['--json' => true]);
        $commands = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))
            ->pluck('command')
            ->implode("\n");

        $this->assertStringContainsString('bookings:cancel-no-show', $commands);
        $this->assertStringContainsString('reminders:send-service', $commands);
        $this->assertStringContainsString('sanctum:prune-expired', $commands);
    }
}
