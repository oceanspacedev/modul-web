<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen Builder untuk Job Description: level jabatan (Wewenang hanya untuk Leader ke atas), file sumber poin jobdesk
 * (unggahan sendiri atau lampiran Permintaan Dokumen), logo kop, dan penanda tangan "Diketahui oleh" / "Disetujui oleh".
 * Nama "Disetujui oleh" memakai kolom approved_by yang sudah ada. edit_token = halaman editor yang terakhir menyimpan, untuk
 * mengenali simpanan dari halaman yang sudah usang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_drafts', function (Blueprint $table) {
            $table->boolean('is_leader')->default(false)->after('company');
            $table->string('source_path')->nullable()->after('content');
            $table->string('source_name', 200)->nullable()->after('source_path');
            $table->string('edit_token', 40)->nullable()->after('source_name');
            $table->string('logo_path')->nullable()->after('company');
            $table->string('approved_by_title', 150)->nullable()->after('approved_by');
            $table->string('acknowledged_by', 150)->nullable()->after('approved_by_title');
            $table->string('acknowledged_by_title', 150)->nullable()->after('acknowledged_by');
        });
    }

    public function down(): void
    {
        Schema::table('document_drafts', function (Blueprint $table) {
            $table->dropColumn(['is_leader', 'source_path', 'source_name', 'edit_token', 'logo_path', 'approved_by_title', 'acknowledged_by', 'acknowledged_by_title']);
        });
    }
};
