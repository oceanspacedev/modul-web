<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use Illuminate\Validation\Rule;

/**
 * Aturan form Permintaan Dokumen, satu sumber untuk form web (StoreDocumentRequestRequest) dan API helpdesk (validasi
 * kiriman dan definisi form). Data pemohon, judul, dan prioritas tetap; kolom detail dokumen lainnya diatur per kategori
 * (DocumentRequestForm). Jabatan dan atasan tidak lagi ditanyakan.
 */
class DocumentRequestRules
{
    public const NAMA_MAX = 100;

    public const DIVISI_MAX = 120;

    public const EMAIL_MAX = 150;

    /** Petunjuk kolom email pemohon (form web dan helpdesk). */
    public const EMAIL_EXAMPLE = 'Contoh: nama@mediaselular.com';

    public const EMAIL_HELP = 'Gunakan email kantor dengan domain perusahaan, misal nama@mediaselular.com.';

    public const BADAN_USAHA_MAX = 120;

    public const JUDUL_MAX = 200;

    public const OBS_CATATAN_MAX = 300;

    public const IDEMPOTENCY_KEY_MAX = 64;

    public const WHATSAPP_PATTERN = '/^\+?\d{9,15}$/';

    /**
     * Rapikan isian sebelum divalidasi: nomor WhatsApp tanpa spasi/tanda baca, email huruf kecil, dan jadwal observasi
     * dikosongkan bila kategorinya tidak butuh observasi (nilai lama dari langkah yang tersembunyi tidak boleh membuat
     * pengajuan ditolak tanpa pesan yang terlihat; DocumentRequestService juga mengabaikannya).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input, ?DocumentCategory $category): array
    {
        $input['whatsapp'] = preg_replace('/[\s\-().]/', '', (string) ($input['whatsapp'] ?? ''));
        $input['email'] = mb_strtolower(trim((string) ($input['email'] ?? '')));

        if (! $category?->needs_observation) {
            $input = [...$input, 'obs_tanggal_1' => null, 'obs_tanggal_2' => null, 'obs_catatan' => null];
        }

        return $input;
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(?DocumentCategory $category): array
    {
        return [
            'kategori' => ['required', 'integer', Rule::exists('document_categories', 'id')->where('is_active', true)],
            'nama' => ['required', 'string', 'max:'.self::NAMA_MAX],
            'divisi' => ['required', 'string', 'max:'.self::DIVISI_MAX],
            'departemen' => ['required', Rule::in(DocumentRequest::DEPARTMENTS)],
            'whatsapp' => ['required', 'regex:'.self::WHATSAPP_PATTERN],
            'email' => ['required', 'email', 'max:'.self::EMAIL_MAX],
            'badan_usaha' => ['required', 'string', 'max:'.self::BADAN_USAHA_MAX, Rule::exists('areas', 'name')],
            'proses' => ['required', 'array', 'min:1', 'max:'.DocumentRequest::MAX_PROCESSES],
            'proses.*.judul' => ['required', 'string', 'max:'.self::JUDUL_MAX],
            'proses.*.prioritas' => ['required', Rule::in(OdDocument::PRIORITAS)],
            // Kolom detail dokumen lainnya diatur per kategori di Form Pengajuan.
            ...($category ? DocumentRequestForm::rules($category) : []),
            'obs_tanggal_1' => [Rule::requiredIf((bool) $category?->needs_observation), 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'obs_tanggal_2' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'obs_catatan' => ['nullable', 'string', 'max:'.self::OBS_CATATAN_MAX],
            'idempotency_key' => ['nullable', 'string', 'max:'.self::IDEMPOTENCY_KEY_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(?DocumentCategory $category = null): array
    {
        return [
            ...($category ? DocumentRequestForm::attributes($category) : []),
            'kategori' => 'kategori dokumen',
            'nama' => 'nama',
            'divisi' => 'divisi',
            'departemen' => 'departemen',
            'whatsapp' => 'nomor WhatsApp',
            'email' => 'email',
            'proses' => 'proses',
            'proses.*.judul' => 'judul',
            'proses.*.prioritas' => 'prioritas',
            'badan_usaha' => 'badan usaha',
            'obs_tanggal_1' => 'tanggal observasi pilihan 1',
            'obs_tanggal_2' => 'tanggal observasi pilihan 2',
            'obs_catatan' => 'catatan observasi',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(?DocumentCategory $category = null): array
    {
        return [
            'whatsapp.regex' => 'Nomor WhatsApp harus 9–15 digit.',
            'obs_tanggal_1.after_or_equal' => 'Tanggal observasi tidak boleh di masa lalu.',
            'obs_tanggal_2.after_or_equal' => 'Tanggal observasi tidak boleh di masa lalu.',
            ...($category ? DocumentRequestForm::messages($category) : []),
        ];
    }
}
