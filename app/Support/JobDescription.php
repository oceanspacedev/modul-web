<?php

namespace App\Support;

use App\Models\DocumentDraft;

/**
 * Isi Job Description dalam susunan template perusahaan, dipakai editor kertas (jobdesk-editor) maupun Word
 * (JobDescriptionWord) supaya keduanya hanya menggambar: kop, A. Identitas Jabatan, B. Ringkasan Pekerjaan, C. Tabel
 * Tugas dan Tanggung Jawab (nomor bersambung antar kategori), D. Wewenang khusus Leader ke atas, Kualifikasi dengan
 * huruf berikutnya, lalu tanda tangan.
 *
 * Nilai disimpan apa adanya (kosong tetap kosong); setiap daftar poin berisi minimal satu poin, kosong bila belum
 * diisi, supaya kertas dan Word selalu punya baris untuk setiap kategori.
 */
final class JobDescription
{
    /**
     * Kata di nama posisi yang menandakan jabatan Leader ke atas. Dipakai form (PHP dan JavaScript) untuk memilih level
     * lebih dulu; pilihan pengguna tetap yang berlaku.
     */
    public const LEADER_TITLES = '(?<![\p{L}])(?:leader|lead|supervisor|spv|superintendent|manager|manajer|kepala|ketua|head|koordinator|coordinator|direktur|director|chief|foreman|mandor|pimpinan)(?![\p{L}])';

    /** Bagian isi yang juga ditanyakan di form dan disunting di kertas; keduanya menunjuk nilai yang sama. */
    public const IDENTITY = ['reports_to', 'subordinates'];

    /** Bagian poin tugas yang punya judul sendiri (Wewenang), bukan kategori di tabel tugas. */
    public const AUTHORITY = 'authority';

    /**
     * Istilah asing ditulis miring utuh per kata, tanpa membedakan huruf besar. %s = istilah yang sudah di-escape,
     * dipisah |. Pola yang sama dipakai editor (JavaScript) supaya hasil miring di layar sama dengan Word.
     */
    public const TERM_PATTERN = '(?<![\p{L}\p{N}])(%s)(?![\p{L}\p{N}])';

    /**
     * @param  array<string, array{letter: string|null, title: string}>  $headings  letter null = bagian tidak dipakai pada level ini
     * @param  list<array{number: string, label: string, value: string|null, indent: bool, field: string|null, terms: bool}>  $identity  value null = tanpa titik dua, terms = istilah asing miring
     * @param  list<array{key: string, label: string, leader_only: bool}>  $categories  kategori yang bisa dipilih untuk poin tugas
     * @param  list<array{number: int, key: string, text: string, category: string, span: int}>  $duties  span = jumlah baris kategori pada baris pertamanya, 0 untuk baris lanjutan
     * @param  list<string>  $authority  tetap terisi walau level Staff, supaya poinnya kembali saat level diganti
     * @param  list<array{number: string, label: string, italic: bool, value: string|null, field: string|null, list: string|null, points: list<string>}>  $qualifications  value null = baris berisi daftar poin
     * @param  list<array{label: string, title: string, person: string, title_field: string, person_field: string}>  $signers
     * @param  list<string>  $foreignTerms
     */
    public function __construct(
        public readonly string $company,
        public readonly string $position,
        public readonly string $number,
        public readonly string $revision,
        public readonly string $effectiveDate,
        public readonly ?string $logoPath,
        public readonly bool $isLeader,
        public readonly array $headings,
        public readonly array $identity,
        public readonly string $summary,
        public readonly array $categories,
        public readonly array $duties,
        public readonly array $authority,
        public readonly array $qualifications,
        public readonly array $signers,
        public readonly array $foreignTerms = [],
    ) {}

    public static function from(DocumentDraft $draft): self
    {
        $content = $draft->sections();
        $points = fn (array $list) => $list === [] ? [''] : array_values($list);

        $categories = collect($draft->template()['sections'])
            ->filter(fn (array $section) => isset($section['group']))
            ->map(fn (array $section) => ['key' => $section['key'], 'label' => $section['label'], 'leader_only' => ! empty($section['leader_only'])])
            ->values()
            ->all();

        $duties = [];
        foreach ($categories as $category) {
            if ($category['key'] === self::AUTHORITY) {
                continue;
            }

            $rows = $points($content[$category['key']]);
            foreach ($rows as $i => $text) {
                $duties[] = ['number' => count($duties) + 1, 'key' => $category['key'], 'text' => $text, 'category' => $category['label'], 'span' => $i === 0 ? count($rows) : 0];
            }
        }

        $isLeader = (bool) $draft->is_leader;
        $headings = [];
        $letter = 'A';
        foreach ([
            'identity' => 'IDENTITAS JABATAN',
            'summary' => 'RINGKASAN PEKERJAAN',
            'duties' => 'TUGAS DAN TANGGUNG JAWAB',
            self::AUTHORITY => 'WEWENANG',
            'qualifications' => 'KUALIFIKASI & KOMPETENSI',
        ] as $key => $title) {
            $headings[$key] = ['letter' => $key !== self::AUTHORITY || $isLeader ? $letter++ : null, 'title' => $title];
        }

        $physical = array_values(array_filter(array_map('trim', preg_split('/\R/', $content['physical']))));
        $text = fn (string $number, string $label, string $key) => ['number' => $number, 'label' => $label, 'italic' => false, 'value' => $content[$key], 'field' => "content[{$key}]", 'list' => null, 'points' => []];
        $list = fn (string $number, string $label, string $key, array $items, bool $italic = false) => ['number' => $number, 'label' => $label, 'italic' => $italic, 'value' => null, 'field' => null, 'list' => $key, 'points' => $points($items)];

        return new self(
            company: (string) $draft->company,
            position: (string) $draft->title,
            number: (string) $draft->document_number,
            revision: (string) $draft->revision,
            effectiveDate: $draft->effective_date?->format('d/m/Y') ?? '',
            logoPath: $draft->logo_path,
            isLeader: $isLeader,
            headings: $headings,
            identity: [
                ['number' => '1', 'label' => 'Nama Jabatan', 'value' => (string) $draft->title, 'indent' => false, 'field' => 'title', 'terms' => false],
                ['number' => '2', 'label' => 'Divisi', 'value' => (string) $draft->department, 'indent' => false, 'field' => 'department', 'terms' => false],
                ['number' => '3', 'label' => 'Kedudukan Dalam Organisasi', 'value' => null, 'indent' => false, 'field' => null, 'terms' => false],
                ['number' => '', 'label' => 'a. Atasan Langsung', 'value' => $content['reports_to'], 'indent' => true, 'field' => 'content[reports_to]', 'terms' => false],
                ['number' => '', 'label' => 'b. Bawahan Langsung', 'value' => $content['subordinates'], 'indent' => true, 'field' => 'content[subordinates]', 'terms' => true],
            ],
            summary: $content['summary'],
            categories: $categories,
            duties: $duties,
            authority: $points($content[self::AUTHORITY]),
            qualifications: [
                $text('1.', 'Pendidikan', 'education'),
                $text('2.', 'Pengalaman', 'experience'),
                $list('3.', 'Standar Fisik & Mental', 'physical', $physical),
                $list('4.', 'Soft Skill', 'soft_skills', $content['soft_skills'], true),
                $list('5.', 'Hard Skill', 'hard_skills', $content['hard_skills'], true),
            ],
            signers: [
                ['label' => 'Diketahui oleh,', 'title' => (string) $draft->acknowledged_by_title, 'person' => (string) $draft->acknowledged_by, 'title_field' => 'acknowledged_by_title', 'person_field' => 'acknowledged_by'],
                ['label' => 'Disetujui oleh,', 'title' => (string) $draft->approved_by_title, 'person' => (string) $draft->approved_by, 'title_field' => 'approved_by_title', 'person_field' => 'approved_by'],
            ],
            foreignTerms: $content['foreign_terms'],
        );
    }

    public static function isLeaderTitle(string $title): bool
    {
        return preg_match('/'.self::LEADER_TITLES.'/iu', $title) === 1;
    }

    /** Regex istilah asing (PHP) dari daftar istilah, istilah terpanjang didahulukan supaya "key account" tidak terpotong oleh "account". */
    public static function termRegex(array $terms): ?string
    {
        $terms = collect($terms)
            ->map(fn (string $term) => trim($term))
            ->filter()
            ->unique(fn (string $term) => mb_strtolower($term))
            ->sortByDesc(fn (string $term) => mb_strlen($term))
            ->map(fn (string $term) => preg_quote($term, '/'));

        return $terms->isEmpty() ? null : '/'.sprintf(self::TERM_PATTERN, $terms->implode('|')).'/iu';
    }

    /**
     * Pecah teks menjadi potongan biasa dan miring menurut istilah asing draf.
     *
     * @return list<array{text: string, italic: bool}>
     */
    public function runs(string $text): array
    {
        $regex = self::termRegex($this->foreignTerms);

        if ($regex === null || $text === '') {
            return $text === '' ? [] : [['text' => $text, 'italic' => false]];
        }

        $runs = [];
        foreach (preg_split($regex, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $i => $piece) {
            if ($piece !== '') {
                $runs[] = ['text' => $piece, 'italic' => $i % 2 === 1];
            }
        }

        return $runs;
    }
}
