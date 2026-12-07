<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('plate_number', 15)->unique();
            $table->string('type', 30);
            $table->string('brand_model', 100);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('current_km')->default(0);
            // Kendaraan tidak dihapus permanen, hanya dinonaktifkan agar riwayat servis tetap utuh.
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
