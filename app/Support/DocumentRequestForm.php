<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\DocumentRequestField;
use App\Models\OdDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Kolom detail dokumen per Kategori Dokumen di form Permintaan Dokumen (form web dan API helpdesk). Kategori yang belum
 * diatur di halaman Form Pengajuan memakai kolom bawaan dari defaults(). Judul dan prioritas selalu ada dan diatur di
 * DocumentRequestRules.
 */
class DocumentRequestForm
{
    /** Kategori yang bawaannya tidak menanyakan sistem/alat yang dipakai. */
    public const CODES_WITHOUT_SISTEM = ['SOP', 'SE', 'MEMO'];

    /** Lampiran bawaan kategori ini boleh sampai 20 MB per file. */
    public const CODES_WITH_LARGE_FILES = ['IK'];

    /**
     * @return Collection<int, DocumentRequestField>
     */
    public static function fields(DocumentCategory $category): Collection
    {
        $category->loadMissing('requestFields');

        $fields = $category->requestFields->isNotEmpty() ? $category->requestFields : self::defaults($category);

        // Kunci inti (judul, prioritas) tidak pernah menjadi kolom, termasuk dari data lama.
        return $fields->reject(fn (DocumentRequestField $field) => in_array($field->key, DocumentRequestField::RESERVED_KEYS, true))->values();
    }

    public static function isCustomized(DocumentCategory $category): bool
    {
        $category->loadMissing('requestFields');

        return $category->requestFields->isNotEmpty();
    }

    /**
     * Kolom bawaan: kategori bertemplate (mis. JD) meminta keterangan baru/revisi dan template terisi; kategori lain
     * meminta uraian, sistem/alat (kecuali SOP, SE, MEMO), dan lampiran pendukung.
     *
     * @return Collection<int, DocumentRequestField>
     */
    public static function defaults(DocumentCategory $category): Collection
    {
        $code = strtoupper((string) $category->code);

        $fields = $category->hasTemplate() ? [
            ['key' => 'jenis_pengajuan', 'type' => DocumentRequestField::TYPE_CHOICE, 'label' => 'Keterangan', 'required' => true,
                'options' => OdDocument::JENIS_PENGAJUAN],
            ['key' => 'template', 'type' => DocumentRequestField::TYPE_FILE, 'label' => 'Template terisi', 'required' => true,
                'help' => 'Silakan unduh template, isi, kemudian unggah pada kolom di bawah ini.', 'show_template' => true,
                'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'max_files' => 1],
        ] : array_values(array_filter([
            ['key' => 'tujuan', 'type' => DocumentRequestField::TYPE_TEXTAREA, 'label' => 'Uraian', 'required' => true,
                'help' => 'Jelaskan proses yang perlu didokumentasikan dan alasannya.', 'min_length' => 10, 'max_length' => DocumentRequestField::TEXTAREA_LIMIT],
            in_array($code, self::CODES_WITHOUT_SISTEM, true) ? null : ['key' => 'sistem', 'type' => DocumentRequestField::TYPE_TEXT,
                'label' => 'Sistem / alat yang dipakai', 'placeholder' => 'Contoh: Accurate, Excel', 'max_length' => 200],
            ['key' => 'lampiran', 'type' => DocumentRequestField::TYPE_FILE, 'label' => 'Lampiran pendukung',
                'extensions' => DocumentRequestField::DEFAULT_EXTENSIONS, 'max_files' => 5,
                'max_mb' => in_array($code, self::CODES_WITH_LARGE_FILES, true) ? 20 : 10],
        ]));

        return collect($fields)->values()->map(fn (array $field, int $index) => new DocumentRequestField([
            'required' => false, ...$field, 'sort' => $index + 1, 'document_category_id' => $category->getKey(),
        ]));
    }

    /**
     * Aturan validasi kolom detail dokumen (di bawah proses.*).
     *
     * @return array<string, mixed>
     */
    public static function rules(DocumentCategory $category): array
    {
        $rules = [];

        foreach (self::fields($category) as $field) {
            $key = 'proses.*.'.$field->key;
            $presence = $field->required ? 'required' : 'nullable';

            switch ($field->type) {
                case DocumentRequestField::TYPE_CHOICE:
                    // Dicek apa adanya (Rule::in mengubah pilihan jadi teks sehingga tanda \ di pilihan bisa merusaknya).
                    $options = array_map('strval', (array) $field->options);
                    $rules[$key] = [$presence, 'string', function (string $attribute, mixed $value, \Closure $fail) use ($options) {
                        if (! in_array($value, $options, true)) {
                            $fail('Pilihan :attribute tidak tersedia.');
                        }
                    }];
                    break;
                case DocumentRequestField::TYPE_DATE:
                    $rules[$key] = [$presence, 'date_format:Y-m-d'];
                    break;
                case DocumentRequestField::TYPE_FILE:
                    $file = ['file', 'extensions:'.implode(',', $field->fileExtensions()), 'max:'.($field->maxMb() * 1024)];
                    if ($field->multipleFiles()) {
                        $rules[$key] = [$presence, 'array', ...($field->required ? ['min:1'] : []), 'max:'.$field->maxFiles()];
                        $rules[$key.'.*'] = $file;
                    } else {
                        $rules[$key] = [$presence, ...$file];
                    }
                    break;
                default:
                    $rules[$key] = [$presence, 'string', ...($field->min_length ? ['min:'.$field->min_length] : []), 'max:'.$field->maxLength()];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(DocumentCategory $category): array
    {
        return self::fields($category)->flatMap(fn (DocumentRequestField $field) => [
            'proses.*.'.$field->key => $field->label,
            'proses.*.'.$field->key.'.*' => $field->label,
        ])->all();
    }

    /**
     * @return array<string, string>
     */
    public static function messages(DocumentCategory $category): array
    {
        return self::fields($category)->flatMap(function (DocumentRequestField $field) {
            $key = 'proses.*.'.$field->key;
            if ($field->type === DocumentRequestField::TYPE_DATE) {
                return [$key.'.date_format' => "{$field->label} harus berupa tanggal yang valid."];
            }
            if (! $field->isFile()) {
                return [];
            }
            $each = $field->multipleFiles() ? $key.'.*' : $key;

            return [
                $each.'.extensions' => "{$field->label} harus berupa {$field->fileTypesLabel()}.",
                $each.'.max' => "Ukuran {$field->label} maksimal {$field->maxMb()} MB per file.",
                $each.'.uploaded' => "{$field->label} gagal diunggah. Pastikan ukurannya maksimal {$field->maxMb()} MB.",
                ...($field->multipleFiles() ? [$key.'.max' => "{$field->label} maksimal {$field->maxFiles()} file per dokumen."] : []),
            ];
        })->all();
    }

    /**
     * Isian satu dokumen yang tersimpan di od_documents: kolom bawaan (tujuan, sistem, jenis_pengajuan) dan answers
     * untuk kolom tambahan. answers berupa daftar berurutan [{key, label, value}] (bukan objek berkunci, yang urutannya
     * diacak MySQL), lengkap dengan label supaya tetap terbaca bila kolomnya kelak dihapus.
     *
     * @param  array<string, mixed>  $process
     * @return array<string, mixed>
     */
    public static function columns(DocumentCategory $category, array $process): array
    {
        $columns = array_fill_keys(DocumentRequestField::COLUMN_KEYS, null);
        $answers = [];

        foreach (self::fields($category) as $field) {
            if ($field->isFile()) {
                continue;
            }
            $value = $process[$field->key] ?? null;
            $value = is_string($value) ? trim($value) : null;

            if (in_array($field->key, DocumentRequestField::COLUMN_KEYS, true)) {
                $columns[$field->key] = filled($value) ? $value : null;
            } elseif (filled($value)) {
                $answers[] = ['key' => $field->key, 'label' => $field->label, 'value' => $value];
            }
        }

        return [...$columns, 'answers' => $answers ?: null];
    }

    /**
     * File kiriman satu dokumen beserta kolomnya.
     *
     * @param  array<string, mixed>  $process
     * @return list<array{field: DocumentRequestField, file: UploadedFile}>
     */
    public static function files(DocumentCategory $category, array $process): array
    {
        $files = [];
        foreach (self::fields($category)->filter(fn (DocumentRequestField $field) => $field->isFile()) as $field) {
            foreach (array_filter(is_array($process[$field->key] ?? null) ? $process[$field->key] : [$process[$field->key] ?? null]) as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = ['field' => $field, 'file' => $file];
                }
            }
        }

        return $files;
    }
}
