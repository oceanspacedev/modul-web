<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aturan penilaian dari catatan meeting, diatur pelatih per pelatihan. Semuanya jam pada hari pelatihan;
        // kosong berarti mengikuti jam mulai pelatihan (batas tepat waktu, awal hitungan kamera) atau tanpa batas
        // (akhir hitungan kamera).
        Schema::table('trainings', function (Blueprint $table) {
            $table->time('meeting_on_time_until')->nullable();
            $table->time('meeting_camera_from')->nullable();
            $table->time('meeting_camera_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropColumn(['meeting_on_time_until', 'meeting_camera_from', 'meeting_camera_until']);
        });
    }
};
