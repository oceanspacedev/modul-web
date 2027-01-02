<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Nama yang memproses SE atau MEMO (sering bukan pengguna aplikasi), tampil di Ekspor Achievement Tahunan. */
    public function up(): void
    {
        Schema::table('od_documents', function (Blueprint $table) {
            $table->string('diproses_oleh', 100)->nullable()->after('pic_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('od_documents', function (Blueprint $table) {
            $table->dropColumn('diproses_oleh');
        });
    }
};
