<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form presensi kini bisa disusun per pelatihan dengan mekanisme yang sama seperti form evaluasi: kolomnya disimpan
 * di training_evaluation_questions (dibedakan lewat kolom form) dan jawaban peserta di
 * training_participants.attendance_answers ([id kolom => jawaban]). Pertanyaan evaluasi yang sudah ada otomatis
 * bernilai form = evaluation. Pelatihan tanpa kolom presensi tetap memakai foto bukti lama (attendance_proof).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_evaluation_questions', function (Blueprint $table) {
            $table->string('form', 20)->default('evaluation')->after('training_id');
            $table->index(['training_id', 'form', 'position']);
        });

        Schema::table('training_participants', function (Blueprint $table) {
            $table->json('attendance_answers')->nullable()->after('attendance_proof');
        });
    }

    public function down(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            $table->dropColumn('attendance_answers');
        });

        Schema::table('training_evaluation_questions', function (Blueprint $table) {
            $table->dropIndex(['training_id', 'form', 'position']);
            $table->dropColumn('form');
        });
    }
};
