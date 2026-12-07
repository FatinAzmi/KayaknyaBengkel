<?php

namespace App\Modules\Notification\Console;

use App\Modules\Notification\Services\ServiceReminderService;
use Illuminate\Console\Command;

class SendServiceReminders extends Command
{
    protected $signature = 'reminders:send-service';

    protected $description = 'Kirim pengingat servis berkala yang sudah mendekati jatuh tempo';

    public function handle(ServiceReminderService $service): int
    {
        $this->info($service->sendDue().' pengingat servis dikirim.');

        return self::SUCCESS;
    }
}
