<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Langkah form Job Description yang sudah diatur OD Leader ikut mendapat Poin Jobdesk (tempat menempel poin atau
 * mengunggah file) dan Bawahan Langsung. Tanpa keduanya form baru tidak punya sumber untuk dipilah AI, dan langkah itu
 * tidak bisa ditambahkan sendiri dari Atur langkah. Langkah lain tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        $categories = DB::table('document_categories')->whereRaw('upper(code) = ?', ['JD'])->pluck('id');

        foreach ($categories as $categoryId) {
            $table = fn () => DB::table('document_builder_questions')->where('document_category_id', $categoryId);
            $keys = $table()->orderBy('sort')->orderBy('id')->pluck('key');

            if ($keys->isEmpty() || $keys->contains('raw_points')) {
                continue;
            }

            // Dulu satu langkah untuk atasan sekaligus bawahan; label yang sudah diganti OD Leader dibiarkan.
            $table()->where('key', 'reports_to')->where('label', 'Atasan dan Bawahan')->update([
                'label' => 'Atasan Langsung',
                'hint' => 'Jabatan atasan langsung posisi ini',
                'placeholder' => 'Contoh: Supervisor Operasional',
            ]);

            $this->insertAfter($categoryId, $keys->contains('department') ? 'department' : 'title', [
                'key' => 'raw_points',
                'label' => 'Poin Jobdesk',
                'hint' => 'Tempel poin jobdesk apa adanya, atau unggah filenya',
                'placeholder' => 'Contoh: input data harian, rekap laporan mingguan ke supervisor, cek kelengkapan dokumen vendor',
                'type' => 'textarea',
                'required' => true,
            ]);

            if ($keys->contains('reports_to') && ! $keys->contains('subordinates')) {
                $this->insertAfter($categoryId, 'reports_to', [
                    'key' => 'subordinates',
                    'label' => 'Bawahan Langsung',
                    'hint' => 'Jabatan yang dibawahi, kosongkan bila tidak ada',
                    'placeholder' => 'Contoh: Staff Admin, Driver',
                    'type' => 'input',
                    'required' => false,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Langkahnya dibiarkan: OD Leader bisa sudah mengubahnya, dan form lama menampilkannya sebagai langkah biasa.
    }

    private function insertAfter(int $categoryId, string $key, array $step): void
    {
        $table = fn () => DB::table('document_builder_questions')->where('document_category_id', $categoryId);
        $sort = (int) $table()->where('key', $key)->value('sort');

        $table()->where('sort', '>', $sort)->increment('sort');
        $table()->insert([...$step, 'document_category_id' => $categoryId, 'sort' => $sort + 1, 'created_at' => now(), 'updated_at' => now()]);
    }
};
