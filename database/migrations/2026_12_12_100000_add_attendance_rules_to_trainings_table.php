<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Syarat hadir untuk presensi dari catatan meeting, diatur pelatih per pelatihan. Semuanya opsional: kosong
        // berarti syarat itu tidak dipakai, dan peserta yang tercatat masuk meeting dihitung hadir.
        Schema::table('trainings', function (Blueprint $table) {
            $table->unsignedSmallInteger('meeting_max_late_minutes')->nullable();
            $table->unsignedSmallInteger('meeting_min_minutes')->nullable();
            $table->string('meeting_camera_rule', 12)->nullable();
        });

        // Rincian yang dipakai saat presensi disimpan dari catatan meeting (jam masuk, ketepatan waktu, lama di
        // meeting, kamera, alasan), supaya rekap menampilkan dasar keputusannya walau aturan atau catatannya berubah.
        Schema::table('training_participants', function (Blueprint $table) {
            $table->json('attendance_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn(['meeting_max_late_minutes', 'meeting_min_minutes', 'meeting_camera_rule']);
        });

        Schema::table('training_participants', function (Blueprint $table) {
            $table->dropColumn('attendance_details');
        });
    }
};
