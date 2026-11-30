<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kolom detail dokumen di form Permintaan Dokumen milik sebuah Kategori Dokumen (diatur OD Leader di halaman
 * Form Pengajuan). Judul dan prioritas selalu ada dan tidak termasuk di sini. Kolom bawaan (BUILTIN) disimpan di
 * kolom tetap od_documents / jenis lampiran yang sudah ada; kolom lain di od_documents.answers atau sebagai lampiran
 * dengan field_key.
 */
class DocumentRequestField extends Model
{
    public const TYPE_TEXT = 'text';

    public const TYPE_TEXTAREA = 'textarea';

    public const TYPE_CHOICE = 'choice';

    public const TYPE_DATE = 'date';

    public const TYPE_FILE = 'file';

    public const TYPES = [
        self::TYPE_TEXT => 'Jawaban singkat',
        self::TYPE_TEXTAREA => 'Jawaban panjang',
        self::TYPE_CHOICE => 'Pilihan',
        self::TYPE_DATE => 'Tanggal',
        self::TYPE_FILE => 'File',
    ];

    /** Kolom bawaan dan tipenya yang tidak bisa diganti (data lama, OD Report, dan Dokumen Builder memakainya). */
    public const BUILTIN = [
        'tujuan' => self::TYPE_TEXTAREA,
        'sistem' => self::TYPE_TEXT,
        'jenis_pengajuan' => self::TYPE_CHOICE,
        'lampiran' => self::TYPE_FILE,
        'template' => self::TYPE_FILE,
    ];

    /** Kolom bawaan yang disimpan di kolom tetap od_documents. */
    public const COLUMN_KEYS = ['tujuan', 'sistem', 'jenis_pengajuan'];

    /** Jenis file yang bisa dipilih untuk kolom File, dikelompokkan untuk halaman pengaturan. */
    public const FILE_GROUPS = [
        'PDF' => ['pdf'],
        'Word' => ['doc', 'docx'],
        'Excel' => ['xls', 'xlsx'],
        'PowerPoint' => ['ppt', 'pptx'],
        'Visio' => ['vsd', 'vsdx'],
        'Teks / CSV' => ['txt', 'csv'],
        'Arsip (ZIP/RAR)' => ['zip', 'rar'],
        'Gambar (JPG/PNG)' => ['jpg', 'jpeg', 'png'],
    ];

    /** Jenis file bawaan untuk lampiran: semua dokumen kantor (termasuk Visio, seperti sebelumnya) dan gambar. */
    public const DEFAULT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'vsd', 'vsdx', 'txt', 'csv', 'zip', 'rar', 'jpg', 'jpeg', 'png'];

    /** Batas teks panjang yang bisa diatur, dan batas bawaan. */
    public const TEXTAREA_LIMIT = 5000;

    public const TEXT_LIMIT = 200;

    /** Batas ukuran per file yang bisa diatur (MB) dan jumlah file per kolom. */
    public const MAX_MB = 20;

    public const MAX_FILES = 10;

    public const MAX_OPTIONS = 50;

    public const MAX_FIELDS = 20;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'show_template' => 'boolean',
            'options' => 'array',
            'extensions' => 'array',
        ];
    }

    /** @return BelongsTo<DocumentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    /** Kunci yang dipakai form inti dan tidak boleh menjadi kolom. */
    public const RESERVED_KEYS = ['judul', 'prioritas'];

    /** Panjang maksimal satu pilihan jawaban; Keterangan (jenis_pengajuan) mengikuti panjang kolomnya. */
    public const OPTION_LIMIT = 200;

    public const JENIS_PENGAJUAN_LIMIT = 50;

    public static function optionLimit(string $key): int
    {
        return $key === 'jenis_pengajuan' ? self::JENIS_PENGAJUAN_LIMIT : self::OPTION_LIMIT;
    }

    /** Kunci kolom yang boleh dikirim dari halaman Form Pengajuan. */
    public static function isAllowedKey(string $key, DocumentCategory $category): bool
    {
        if (in_array($key, self::RESERVED_KEYS, true)) {
            return false;
        }

        return isset(self::BUILTIN[$key])
            || preg_match('/^f_[a-z0-9]{8}$/', $key) === 1
            || $category->requestFields()->where('key', $key)->exists();
    }

    /** @return list<string> */
    public static function allExtensions(): array
    {
        return array_merge(...array_values(self::FILE_GROUPS));
    }

    public function isBuiltin(): bool
    {
        return isset(self::BUILTIN[$this->key]);
    }

    public function isFile(): bool
    {
        return $this->type === self::TYPE_FILE;
    }

    public function multipleFiles(): bool
    {
        return $this->isFile() && (int) $this->max_files > 1;
    }

    /** Batas karakter teks: yang diatur, atau batas bawaan tipenya. */
    public function maxLength(): int
    {
        $limit = $this->type === self::TYPE_TEXTAREA ? self::TEXTAREA_LIMIT : self::TEXT_LIMIT;

        return min($limit, (int) ($this->max_length ?: $limit));
    }

    public function maxMb(): int
    {
        return max(1, min(self::MAX_MB, (int) ($this->max_mb ?: 10)));
    }

    public function maxFiles(): int
    {
        return max(1, min(self::MAX_FILES, (int) ($this->max_files ?: 1)));
    }

    /** @return list<string> */
    public function fileExtensions(): array
    {
        $chosen = array_values(array_intersect(self::allExtensions(), array_map('strtolower', (array) $this->extensions)));

        return $chosen ?: self::DEFAULT_EXTENSIONS;
    }

    /** Label jenis file untuk pengguna, mis. "PDF, Word, Gambar (JPG/PNG)". */
    public function fileTypesLabel(): string
    {
        $extensions = $this->fileExtensions();

        return collect(self::FILE_GROUPS)
            ->filter(fn (array $group) => array_intersect($group, $extensions) !== [])
            ->keys()->implode(', ');
    }

    /** Jenis lampiran (od_document_attachments.kind) untuk file dari kolom ini. */
    public function attachmentKind(): string
    {
        return $this->key === 'template' ? OdDocumentAttachment::KIND_TEMPLATE : OdDocumentAttachment::KIND_LAMPIRAN;
    }

    /**
     * Bentuk untuk halaman pengaturan (dan old() saat validasi gagal).
     *
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'help' => (string) $this->help,
            'placeholder' => (string) $this->placeholder,
            'required' => (bool) $this->required,
            'options' => implode("\n", (array) $this->options),
            'min_length' => $this->min_length,
            'max_length' => $this->max_length,
            'extensions' => $this->isFile() ? $this->fileExtensions() : self::DEFAULT_EXTENSIONS,
            'max_mb' => $this->isFile() ? $this->maxMb() : null,
            'max_files' => $this->isFile() ? $this->maxFiles() : null,
            'show_template' => (bool) $this->show_template,
        ];
    }
}
