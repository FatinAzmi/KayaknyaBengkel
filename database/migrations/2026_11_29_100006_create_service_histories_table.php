<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_histories', function (Blueprint $table) {
            $table->id();
            // unique: satu booking selesai menghasilkan paling banyak satu riwayat (1 : 0..1).
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('service_type_id')->constrained('service_types')->restrictOnDelete();
            $table->date('service_date');
            $table->unsignedInteger('odometer_km')->nullable();
            $table->text('notes')->nullable();
            $table->date('next_due_date')->nullable();
            $table->unsignedInteger('next_due_km')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();

            // Riwayat per kendaraan (E16) dan pencarian pengingat jatuh tempo oleh scheduler.
            $table->index(['vehicle_id', 'service_date']);
            $table->index(['next_due_date', 'reminder_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_histories');
    }
};
