<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Syarat hadir untuk presensi dari catatan meeting (batas terlambat, lama minimal di meeting, aturan kamera)
        // tidak jadi dipakai: peserta yang tercatat masuk meeting dihitung hadir, sedangkan keterlambatan, durasi dan
        // kamera hanya ditampilkan sebagai informasi. Tiga kolom ini tidak diisi atau dibaca aplikasi, jadi dibuang.
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn(['meeting_max_late_minutes', 'meeting_min_minutes', 'meeting_camera_rule']);
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->unsignedSmallInteger('meeting_max_late_minutes')->nullable();
            $table->unsignedSmallInteger('meeting_min_minutes')->nullable();
            $table->string('meeting_camera_rule', 12)->nullable();
        });
    }
};
