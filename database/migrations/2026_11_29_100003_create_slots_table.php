<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slots', function (Blueprint $table) {
            $table->id();
            $table->date('slot_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('capacity_units');
            $table->unsignedInteger('used_units')->default(0);
            $table->timestamps();

            // Satu slot per tanggal dan jam mulai; juga mendukung pencarian slot per tanggal (KNF-01).
            $table->unique(['slot_date', 'start_time']);
        });

        // Kuota terpakai tidak boleh melebihi kapasitas (aturan integritas Bab 4).
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE slots ADD CONSTRAINT slots_used_lte_capacity CHECK (used_units <= capacity_units)');
            DB::statement('ALTER TABLE slots ADD CONSTRAINT slots_end_after_start CHECK (end_time > start_time)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('slots');
    }
};
