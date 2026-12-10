<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penolakan dokumen dari Permintaan Masuk: kapan ditolak dan alasannya (ditampilkan ke pemohon). Dokumen yang ditolak
 * berstatus batal, jadi tidak ikut dihitung di progres dan laporan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('od_documents', function (Blueprint $table) {
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('od_documents', function (Blueprint $table) {
            $table->dropColumn(['rejected_at', 'reject_reason']);
        });
    }
};
