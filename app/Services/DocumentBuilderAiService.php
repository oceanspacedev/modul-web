<?php

namespace App\Services;

use App\Models\DocumentDraft;
use App\Support\Ai\AiSettings;
use App\Support\DocumentBuilderContent;
use App\Support\DocumentBuilderTemplates;
use App\Support\JobDescription;
use Exception;

/**
 * Menyusun isi Dokumen Builder dengan AI dari jawaban form bertahap. Memakai pemanggil AI yang sama dengan
 * pembuat soal (model cadangan, pesan error API key), hanya prompt dan bentuk hasilnya yang berbeda.
 */
class DocumentBuilderAiService extends GeminiQuestionService
{
    /**
     * Poin baku jobdesk yang ditambahkan aplikasi, bukan AI: bagian => [pola padanan => poin]. Poin tidak ditambahkan
     * bila salah satu poin tugas sudah cocok dengan polanya. {atasan} = atasan langsung.
     */
    private const JOBDESK_STANDARD_POINTS = [
        'responsibilities' => [
            '/rahasia.*perusahaan/iu' => 'Bertanggung jawab atas rahasia perusahaan.',
            '/(?:kebersihan|kerapian).*\b(?:area|tempat|lingkungan) kerja/iu' => 'Menjaga kebersihan dan kerapian pada area kerjanya masing-masing.',
            '/\b(?:mematuhi|melaksanakan)\b.*\bperintah\b/iu' => 'Mematuhi dan melaksanakan setiap perintah kerja (tugas) yang diberikan oleh atasan dengan baik dan benar.',
        ],
        'reports' => [
            '/\bLPJ\b|laporan pertanggungjawaban/iu' => 'Membuat dan menyerahkan Laporan Pertanggungjawaban (LPJ) kepada {atasan} setiap minggunya.',
        ],
    ];

    /** Hard skill pertama, kecuali sudah ada hard skill yang menyebut Ms. Office atau Microsoft Word (Excel saja tidak cukup). */
    private const JOBDESK_OFFICE_SKILL = 'Mampu mengoperasikan Ms. Office (Microsoft Word, Microsoft Excel, dan Microsoft PowerPoint)';

    private const JOBDESK_OFFICE_PATTERN = '/\bMs\.?\s*Office\b|\bMicrosoft\s+(?:Office|Word)\b/iu';

    private const JOBDESK_DEFAULT_PHYSICAL = 'Sehat jasmani dan rohani';

    /** Soft skill bila AI tidak mengembalikan satu pun. */
    private const JOBDESK_DEFAULT_SOFT_SKILLS = [
        'Kemampuan komunikasi yang baik',
        'Kemampuan analisis yang baik',
        'Kemampuan pemecahan masalah',
        'Kemampuan berinteraksi secara efektif',
        'Kemampuan menangani perubahan',
        'Berorientasi pada pencapaian target/hasil',
        'Kemampuan berpikir kritis/inisiatif',
    ];

    /** Istilah asing yang lazim di jobdesk; yang benar-benar muncul di teks ikut ditulis miring. */
    private const JOBDESK_TERMS = [
        'Microsoft PowerPoint', 'Microsoft Excel', 'Microsoft Word', 'Ms. Office', 'Soft Skill', 'Hard Skill', 'Job Description',
        'Job Analysis', 'Key Performance Indicator', 'Standard Operating Procedure', 'Production Planning and Inventory Control',
        'Return on Ad Spend', 'Return on Investment', 'Gross Merchandise Value', 'Average Order Value', 'Stock Keeping Unit',
        'Customer Service', 'Purchase Order', 'Delivery Order', 'Goods Receipt', 'Quality Control', 'Quality Assurance',
        'Chief Executive Officer', 'Chief Operating Officer', 'Chief Financial Officer', 'Chief Marketing Officer', 'Human Capital',
        'Human Resources', 'Service Level Agreement', 'Warehouse Management System', 'Order Management System',
        'Enterprise Resource Planning', 'Customer Relationship Management', 'Human Resource Information System',
        'Minimum Order Quantity', 'On Time In Full', 'Person in Charge', 'Cash on Delivery', 'First In First Out',
        'First Expired First Out', 'Organization Development', 'Marketplace Specialist', 'Live Streaming Host', 'live streaming',
        'out of stock', 'return rate', 'conversion rate', 'Pivot Table', 'Seller Center', 'E-Commerce', 'marketplace', 'dashboard',
        'campaign', 'bundling', 'voucher', 'website', 'payday', 'leader', 'marketing', 'budget', 'problem solving', 'coaching',
        'leadership', 'reporting', 'follow up', 'stock opname', 'fulfillment', 'deadline', 'feedback', 'platform', 'hero',
    ];

    /** Merek tidak ditulis miring walau AI menyebutnya istilah asing. */
    private const JOBDESK_BRANDS = ['shopee', 'tokopedia', 'tiktok', 'tiktok shop', 'lazada', 'blibli', 'bukalapak', 'whatsapp', 'instagram', 'facebook', 'youtube', 'google', 'meta'];

    /**
     * @return array<string, mixed> isi dokumen per bagian template
     *
     * @throws Exception
     */
    public function compose(DocumentDraft $draft): array
    {
        if (! $this->isConfigured()) {
            throw new Exception(AiSettings::notConfiguredMessage());
        }

        $template = $draft->template();
        $sections = $draft->visibleSections();
        $source = $this->sourcePart($draft, $template);

        $response = $this->callAi([
            ...($source ? [$source] : []),
            ['text' => $this->prompt($draft, $template, $sections, $source ? $draft->source_name : null)],
        ]);
        $decoded = $this->decodeJsonText($response);

        if (! is_array($decoded)) {
            throw new Exception('AI tidak mengembalikan dokumen yang bisa dibaca. Silakan coba lagi.');
        }

        // Model kadang membungkus hasilnya: {"sections": {...}}.
        $raw = is_array($decoded['sections'] ?? null) ? $decoded['sections'] : $decoded;
        $content = DocumentBuilderContent::normalize($sections, $raw);

        if (DocumentBuilderContent::isEmpty($content)) {
            throw new Exception('AI mengembalikan dokumen kosong. Lengkapi jawaban form lalu coba lagi.');
        }

        return DocumentBuilderTemplates::isJobdesk($template) ? $this->completeJobdesk($draft, $sections, $content) : $content;
    }

    protected function prompt(DocumentDraft $draft, array $template, array $sections, ?string $sourceName = null): string
    {
        $category = $draft->category;

        $answers = collect($template['questions'])
            ->map(fn (array $q) => [$q['label'], trim((string) ($draft->answers[$q['key']] ?? ''))])
            ->filter(fn (array $pair) => $pair[1] !== '')
            ->map(fn (array $pair) => "- {$pair[0]}: {$pair[1]}")
            ->implode("\n");

        $shapes = [
            'text' => 'string berisi paragraf (boleh beberapa paragraf dipisah \\n)',
            'list' => 'array of string, satu poin per elemen',
            'items' => 'array of object {"title": string, "text": string}',
            'steps' => 'array of object {"title": string, "text": string}, urut sesuai pelaksanaan',
        ];

        $keys = collect($sections)
            ->map(function (array $s) use ($shapes) {
                $labels = isset($s['item_labels']) ? " (title = {$s['item_labels'][0]}, text = {$s['item_labels'][1]})" : '';

                return "- \"{$s['key']}\" ({$s['label']}): {$s['hint']}. Format: {$shapes[$s['type']]}{$labels}.";
            })
            ->implode("\n");

        $context = collect([
            'Perusahaan / badan usaha' => $draft->company,
            'Departemen' => $draft->department,
            'Level jabatan' => DocumentBuilderTemplates::hasLeaderSections($template) ? ($draft->is_leader ? 'Leader ke atas' : 'Staff / Non-Leader') : null,
            'File sumber terlampir' => $sourceName,
        ])->filter()->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");

        $fromRequest = collect($draft->requestContext())->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
        $fromRequest = $fromRequest !== ''
            ? "\nInfo dari Permintaan Dokumen (pengajuan karyawan; pakai sebagai latar belakang, jawaban penyusun di atas lebih diutamakan):\n{$fromRequest}\n"
            : '';

        $rules = collect($template['rules'] ?? [
            'Gunakan informasi dari penyusun sebagai dasar. Lengkapi bagian yang tidak diisi dengan isi yang wajar dan umum untuk jenis dokumen ini, tanpa mengarang nama orang, nomor peraturan yang tidak pasti, atau angka yang tidak masuk akal.',
            'Tulis isi yang spesifik untuk judul ini, bukan kalimat umum yang bisa dipakai di dokumen mana pun.',
            'Jangan pakai format markdown (tanpa **, #, atau bullet di dalam teks).',
            'Setiap bagian wajib diisi.',
        ])->map(fn (string $rule) => "- {$rule}")->implode("\n");

        return <<<PROMPT
Anda adalah konsultan Organization Development yang berpengalaman menyusun dokumen perusahaan di Indonesia.

Susun dokumen berikut dalam Bahasa Indonesia yang baku, jelas, dan siap dipakai.
Jenis dokumen: {$category->name} ({$category->code}).
{$template['guidance']}

Judul: {$draft->title}
{$context}

Informasi dari penyusun:
{$answers}
{$fromRequest}
Aturan:
{$rules}

Kembalikan HANYA satu objek JSON dengan kunci berikut:
{$keys}
PROMPT;
    }

    /**
     * File sumber poin jobdesk sebagai part AI, dikirim sebelum prompt. Word dan teks yang isinya tidak terbaca ditolak
     * supaya tidak terkirim sebagai file biner.
     *
     * @throws Exception
     */
    private function sourcePart(DocumentDraft $draft, array $template): ?array
    {
        if (! $draft->source_path || ! DocumentBuilderTemplates::sourceQuestion($template)) {
            return null;
        }

        $name = $draft->source_name ?: basename($draft->source_path);
        $localPath = $this->downloadFromDisks([$draft->source_path], 'builder-source-');

        if (! $localPath) {
            throw new Exception("File sumber \"{$name}\" tidak ditemukan di storage. Unggah ulang filenya lewat Susun Ulang.");
        }

        try {
            $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
            $readable = match ($ext) {
                'docx' => $this->extractTextFromDocx($localPath) !== '',
                'txt' => $this->extractTextFromTxt($localPath) !== '',
                default => true,
            };

            if (! $readable) {
                // Dilepas dari draf supaya Coba Lagi tidak gagal karena file yang sama.
                $draft->dropSource();

                throw new Exception("Teks di file \"{$name}\" tidak terbaca (kosong, hanya berisi gambar, atau terkunci kata sandi). Tempel poin jobdesk sebagai teks atau unggah file lain.");
            }

            return $this->buildFilePart($localPath, $ext, $name)
                ?? throw new Exception("File \"{$name}\" terlalu besar untuk dibaca AI. Tempel poin jobdesk sebagai teks atau unggah file yang lebih kecil.");
        } finally {
            @unlink($localPath);
        }
    }

    /**
     * Rapikan hasil AI untuk jobdesk: identitas dari form menang, poin baku dan isi bawaan ditambahkan sekali saja, lalu
     * daftar istilah asing dilengkapi.
     *
     * @throws Exception
     */
    private function completeJobdesk(DocumentDraft $draft, array $sections, array $content): array
    {
        $duties = collect($sections)->filter(fn (array $section) => isset($section['group']))->pluck('key');
        $points = $duties->flatMap(fn (string $key) => $content[$key]);

        if ($points->isEmpty()) {
            throw new Exception('AI tidak menemukan poin tugas di sumber. Periksa poin jobdesk atau filenya lalu coba lagi.');
        }

        // Atasan dan Bawahan Langsung yang diisi di form mengalahkan hasil AI.
        foreach (JobDescription::IDENTITY as $key) {
            if (filled($draft->answers[$key] ?? null)) {
                $content[$key] = trim($draft->answers[$key]);
            }
        }

        $superior = trim($content['reports_to'], ' .-') ?: 'atasan langsung';

        foreach (self::JOBDESK_STANDARD_POINTS as $key => $standard) {
            foreach ($standard as $pattern => $point) {
                if (! $points->contains(fn (string $existing) => preg_match($pattern, $existing))) {
                    $content[$key][] = str_replace('{atasan}', $superior, $point);
                }
            }
        }

        if (! collect($content['hard_skills'])->contains(fn (string $skill) => preg_match(self::JOBDESK_OFFICE_PATTERN, $skill))) {
            array_unshift($content['hard_skills'], self::JOBDESK_OFFICE_SKILL);
        }

        if ($content['soft_skills'] === []) {
            $content['soft_skills'] = self::JOBDESK_DEFAULT_SOFT_SKILLS;
        }

        if ($content['physical'] === '') {
            $content['physical'] = self::JOBDESK_DEFAULT_PHYSICAL;
        }

        $content['foreign_terms'] = $this->jobdeskTerms($content);

        return $content;
    }

    /**
     * Istilah asing draf: usulan AI tanpa merek, ditambah istilah bawaan yang benar-benar muncul di teks. Daftar ini
     * satu-satunya sumber huruf miring, jadi setiap istilahnya bisa dimatikan lewat tombol Miring di editor.
     *
     * @return list<string>
     */
    private function jobdeskTerms(array $content): array
    {
        $text = collect($content)->except('foreign_terms')->flatten()->implode("\n");

        return collect($content['foreign_terms'])
            ->reject(fn (string $term) => in_array(mb_strtolower(trim($term)), self::JOBDESK_BRANDS, true))
            ->merge(array_filter(self::JOBDESK_TERMS, fn (string $term) => preg_match(JobDescription::termRegex([$term]), $text)))
            ->unique(fn (string $term) => mb_strtolower(trim($term)))
            ->values()
            ->all();
    }
}
