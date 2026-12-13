<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat link portal peserta dibuka: kapan, halaman apa, dan dari perangkat mana. Dipakai pemateri untuk memastikan
 * apakah peserta benar sudah membuka link undangannya. Ringkasannya (pertama, terakhir, jumlah) disimpan di
 * training_participants supaya daftar peserta bisa diurutkan dan difilter tanpa menghitung ulang riwayat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_portal_opens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_participant_id')->constrained('training_participants')->cascadeOnDelete();
            $table->string('page', 20);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['training_participant_id', 'created_at']);
        });

        Schema::table('training_participants', function (Blueprint $table) {
            $table->timestamp('portal_first_opened_at')->nullable();
            $table->timestamp('portal_last_opened_at')->nullable();
            $table->unsignedInteger('portal_open_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('training_participants', function (Blueprint $table) {
            $table->dropColumn(['portal_first_opened_at', 'portal_last_opened_at', 'portal_open_count']);
        });

        Schema::dropIfExists('training_portal_opens');
    }
};
