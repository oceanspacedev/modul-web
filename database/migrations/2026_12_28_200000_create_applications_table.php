<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aplikasi yang memakai video dari sini menjadi master data, dan satu video bisa tampil di beberapa aplikasi. Kolom
 * videos.app (satu kunci tetap di kode) dipindahkan ke tabel penghubung.
 */
return new class extends Migration
{
    private const APPLICATIONS = [
        'sam-app' => 'SAM App',
        'sam-web' => 'SAM Web',
        'wms-app' => 'WMS App',
        'wms-web' => 'WMS Web',
        'helpdesk' => 'Helpdesk',
        'dnd' => 'DnD',
        'gais' => 'GAIS',
        'ontime' => 'Ontime',
        'lms' => 'LMS Legal',
        'modul' => 'Modul',
    ];

    /** Kunci videos.app versi lama => kode aplikasinya. */
    private const OLD_KEYS = ['sam' => 'sam-app', 'wms' => 'wms-app'];

    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100)->unique();
            $table->string('url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('application_video', function (Blueprint $table) {
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_id')->constrained()->cascadeOnDelete();
            $table->primary(['application_id', 'video_id']);
        });

        foreach (self::APPLICATIONS as $code => $name) {
            DB::table('applications')->insert(['code' => $code, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach (self::OLD_KEYS as $key => $code) {
            $applicationId = DB::table('applications')->where('code', $code)->value('id');
            DB::table('application_video')->insertUsing(
                ['application_id', 'video_id'],
                DB::table('videos')->where('app', $key)->selectRaw('?, id', [$applicationId]),
            );
        }

        Schema::table('videos', function (Blueprint $table) {
            $table->dropIndex(['app']);
            $table->dropColumn('app');
        });
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->string('app', 20)->nullable()->index()->after('video_type');
        });

        // Versi lama hanya mengenal dua aplikasi HP ini, satu per video; SAM App didahulukan.
        foreach (array_reverse(self::OLD_KEYS) as $key => $code) {
            DB::table('videos')->whereIn('id', DB::table('application_video')->select('video_id')
                ->whereIn('application_id', DB::table('applications')->select('id')->where('code', $code)))
                ->update(['app' => $key]);
        }

        Schema::dropIfExists('application_video');
        Schema::dropIfExists('applications');
    }
};
