<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PIC bawaan Kategori Dokumen bisa lebih dari satu (pengajuan baru di-plot bergiliran), dan nomor WhatsApp pengelola
 * bisa dibatasi ke kategori tertentu supaya kabar pengajuan baru hanya sampai ke pengelola kategorinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_category_pics', function (Blueprint $table) {
            $table->foreignId('document_category_id')->constrained('document_categories')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['document_category_id', 'user_id']);
        });

        DB::table('document_categories')->whereNotNull('pic_user_id')->get(['id', 'pic_user_id'])
            ->each(fn ($category) => DB::table('document_category_pics')->insert(['document_category_id' => $category->id, 'user_id' => $category->pic_user_id]));

        Schema::table('document_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pic_user_id');
        });

        Schema::create('document_category_recipients', function (Blueprint $table) {
            // Nama bawaan foreign key-nya 66 karakter, melebihi batas 64 MySQL.
            $table->foreignId('document_request_recipient_id')->constrained('document_request_recipients', indexName: 'document_category_recipients_recipient_id_foreign')->cascadeOnDelete();
            $table->foreignId('document_category_id')->constrained('document_categories')->cascadeOnDelete();
            $table->primary(['document_request_recipient_id', 'document_category_id'], 'document_category_recipients_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_category_recipients');

        Schema::table('document_categories', function (Blueprint $table) {
            $table->foreignId('pic_user_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
        });

        DB::table('document_category_pics')->orderBy('user_id')->get()->unique('document_category_id')
            ->each(fn ($pic) => DB::table('document_categories')->where('id', $pic->document_category_id)->update(['pic_user_id' => $pic->user_id]));

        Schema::dropIfExists('document_category_pics');
    }
};
