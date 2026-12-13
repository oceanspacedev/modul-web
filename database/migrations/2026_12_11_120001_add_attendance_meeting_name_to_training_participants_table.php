<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nama di meeting yang dipasangkan pelatih dengan peserta saat menyimpan presensi dari catatan meeting, dan
        // kode rapatnya, supaya pasangan yang sudah dibetulkan tampil lagi apa adanya saat presensi diperiksa ulang
        // dan tidak tertimpa saat pelatih membuka rapat lain dari pelatihan yang sama.
        Schema::table('training_participants', function (Blueprint $table) {
            $table->string('attendance_meeting_name')->nullable();
            $table->string('attendance_meeting_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            $table->dropColumn(['attendance_meeting_name', 'attendance_meeting_code']);
        });
    }
};
