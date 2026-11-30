<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form Permintaan Dokumen yang bisa diatur per Kategori Dokumen: kolom detail dokumen disimpan di
 * document_request_fields (kategori tanpa baris memakai kolom bawaan, lihat App\Support\DocumentRequestForm).
 * Jawaban kolom tambahan disimpan di od_documents.answers; file dari kolom tambahan memakai od_document_attachments
 * dengan field_key dan field_label. Jabatan pemohon tidak lagi ditanyakan di form, jadi kolomnya boleh kosong, dan
 * pilihan Keterangan (jenis_pengajuan) boleh lebih panjang dari "Baru"/"Revisi".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_request_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_category_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('type', 20);
            $table->string('label', 100);
            $table->string('help', 300)->nullable();
            $table->string('placeholder', 200)->nullable();
            $table->boolean('required')->default(false);
            $table->json('options')->nullable();
            $table->unsignedSmallInteger('min_length')->nullable();
            $table->unsignedSmallInteger('max_length')->nullable();
            $table->json('extensions')->nullable();
            $table->unsignedTinyInteger('max_mb')->nullable();
            $table->unsignedTinyInteger('max_files')->nullable();
            $table->boolean('show_template')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['document_category_id', 'key']);
        });

        Schema::table('od_documents', function (Blueprint $table) {
            $table->json('answers')->nullable()->after('sistem');
        });

        Schema::table('od_documents', function (Blueprint $table) {
            // Pilihan Keterangan kini bisa diatur sendiri (maks. DocumentRequestField::JENIS_PENGAJUAN_LIMIT karakter).
            $table->string('jenis_pengajuan', 50)->nullable()->change();
        });

        Schema::table('od_document_attachments', function (Blueprint $table) {
            $table->string('field_key', 40)->nullable()->after('kind');
            // Label kolom saat file diunggah, supaya tetap terbaca bila kolomnya kelak dihapus.
            $table->string('field_label', 100)->nullable()->after('field_key');
        });

        Schema::table('document_requests', function (Blueprint $table) {
            $table->string('jabatan', 30)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('od_document_attachments', function (Blueprint $table) {
            $table->dropColumn(['field_key', 'field_label']);
        });

        Schema::table('od_documents', function (Blueprint $table) {
            $table->dropColumn('answers');
        });

        Schema::dropIfExists('document_request_fields');
    }
};
