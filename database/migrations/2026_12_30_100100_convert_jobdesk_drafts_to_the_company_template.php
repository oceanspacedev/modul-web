<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Draf Job Description yang dibuat sebelum template perusahaan dipindahkan ke bagian barunya, supaya isinya tetap
 * tampil dan tercetak. Bagian lama tidak dihapus dari kolom content: KPI, hubungan kerja, dan kondisi kerja tidak punya
 * tempat di template perusahaan, jadi hanya tersimpan.
 *
 * Jawaban form lama digabung jadi poin jobdesk mentah, supaya Susun Ulang tidak mulai dari kosong.
 */
return new class extends Migration
{
    /** Langkah form lama yang jadi bahan poin jobdesk => awalan barisnya. */
    private const OLD_ANSWERS = [
        'purpose' => 'Tujuan posisi: ',
        'responsibilities' => '',
        'daily' => '',
        'coordination' => 'Berkoordinasi dengan: ',
        'authority' => 'Wewenang: ',
        'skills' => 'Kualifikasi: ',
    ];

    public function up(): void
    {
        $categories = DB::table('document_categories')->whereRaw('upper(code) = ?', ['JD'])->pluck('id');

        DB::table('document_drafts')
            ->whereIn('document_category_id', $categories)
            ->whereNotNull('content')
            ->select(['id', 'answers', 'content'])
            ->lazyById()
            ->each(function (object $draft) {
                $old = json_decode($draft->content, true);

                if (! is_array($old) || array_key_exists('administration', $old)) {
                    return;
                }

                $answers = json_decode((string) $draft->answers, true) ?: [];

                DB::table('document_drafts')->where('id', $draft->id)->update([
                    'answers' => json_encode(['raw_points' => $this->rawPoints($answers), ...$answers], JSON_UNESCAPED_UNICODE),
                    'content' => json_encode([...$old, ...$this->convert($old)], JSON_UNESCAPED_UNICODE),
                    // Wewenang draf lama ikut tercetak apa pun jabatannya.
                    'is_leader' => ! empty($old['authority']),
                ]);
            });
    }

    public function down(): void
    {
        // Bagian lama masih ada di kolom content, jadi tidak ada yang perlu dikembalikan.
    }

    private function rawPoints(array $answers): string
    {
        $lines = collect(self::OLD_ANSWERS)
            ->filter(fn (string $prefix, string $key) => filled($answers[$key] ?? null))
            ->map(fn (string $prefix, string $key) => $prefix.trim($answers[$key]));

        // Batas panjang isian Poin Jobdesk di form.
        return mb_substr($lines->implode("\n"), 0, 10000);
    }

    private function convert(array $old): array
    {
        $positions = collect($old['position'] ?? []);
        $position = function (string $pattern) use ($positions): string {
            $item = $positions->first(fn (array $item) => preg_match($pattern, $item['title'] ?? ''));

            return trim($item['text'] ?? '');
        };

        $responsibilities = collect($old['responsibilities'] ?? [])
            ->map(fn (array $item) => collect([$item['title'] ?? '', $item['text'] ?? ''])->map(fn ($part) => trim((string) $part))->filter()->implode(': '));

        [$experience, $education] = collect($old['qualifications'] ?? [])
            ->map(fn (string $point) => rtrim(trim($point), '.'))
            ->partition(fn (string $point) => preg_match('/pengalaman/i', $point));

        return [
            'reports_to' => $position('/atasan/i'),
            'subordinates' => $position('/bawahan/i'),
            'responsibilities' => $responsibilities->merge($old['daily_activities'] ?? [])->filter()->values()->all(),
            'administration' => [],
            'reports' => [],
            'education' => $education->implode('; '),
            'experience' => $experience->implode('; '),
            'physical' => '',
            'soft_skills' => [],
            'hard_skills' => $old['competencies'] ?? [],
            'foreign_terms' => [],
        ];
    }
};
