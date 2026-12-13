<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Asal presensi pelatihan: "manual" (peserta mengisi form presensi di portal) atau "meeting" (pelatih
        // memverifikasi dan menyimpan kehadiran dari catatan meeting, tanpa langkah presensi di portal).
        Schema::table('trainings', function (Blueprint $table) {
            $table->string('attendance_source', 10)->default('manual');
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn('attendance_source');
        });
    }
};
