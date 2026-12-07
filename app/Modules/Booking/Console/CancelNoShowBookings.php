<?php

namespace App\Modules\Booking\Console;

use App\Modules\Booking\Services\NoShowService;
use Illuminate\Console\Command;

class CancelNoShowBookings extends Command
{
    protected $signature = 'bookings:cancel-no-show';

    protected $description = 'Batalkan booking berstatus Dibooking yang tidak dihadiri melewati batas waktu';

    public function handle(NoShowService $service): int
    {
        $this->info($service->cancelOverdue().' booking dibatalkan otomatis.');

        return self::SUCCESS;
    }
}
