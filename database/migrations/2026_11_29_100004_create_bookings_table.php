<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('service_type_id')->constrained('service_types')->restrictOnDelete();
            $table->foreignId('slot_id')->constrained('slots')->restrictOnDelete();
            $table->foreignId('mechanic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', [
                'dibooking',
                'diterima',
                'diperiksa',
                'menunggu_persetujuan',
                'dikerjakan',
                'selesai',
                'diambil',
                'dibatalkan',
            ])->default('dibooking');
            $table->text('customer_note')->nullable();
            $table->unsignedInteger('odometer_km')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            // Booking aktif per pelanggan, daftar booking per status, dan antrean mekanik.
            $table->index(['user_id', 'status']);
            $table->index('status');
            $table->index(['mechanic_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
