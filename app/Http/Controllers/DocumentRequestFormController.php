<?php

namespace App\Http\Controllers;

use App\Models\DocumentCategory;
use App\Models\DocumentRequestField;
use App\Services\DocumentCategoryService;
use App\Support\DocumentRequestForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Form Pengajuan per Kategori Dokumen (OD Leader): kolom detail dokumen yang diisi pemohon di Permintaan Dokumen (form
 * web dan helpdesk). Judul dan prioritas selalu ada dan tidak diatur di sini. Kategori tanpa pengaturan memakai kolom
 * bawaan (DocumentRequestForm::defaults()).
 */
class DocumentRequestFormController extends Controller
{
    public function edit(DocumentCategory $category): View
    {
        $category->load('requestFields');

        return view('document-category.request-form', [
            'title' => 'Form Pengajuan '.$category->code,
            'active' => 'document-category',
            'category' => $category,
            'fields' => DocumentRequestForm::fields($category)->map->toRow()->all(),
            'customized' => DocumentRequestForm::isCustomized($category),
            'copySources' => DocumentCategory::ordered()->whereKeyNot($category->getKey())->get(['id', 'code', 'name']),
        ]);
    }

    public function update(Request $request, DocumentCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'fields' => 'required|array|min:1|max:'.DocumentRequestField::MAX_FIELDS,
            // Kunci hanya kolom inti, kunci yang sudah ada di kategori ini, atau buatan aplikasi (f_xxxxxxxx); judul dan
            // prioritas tidak boleh ditimpa.
            'fields.*.key' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) use ($category) {
                if (filled($value) && ! DocumentRequestField::isAllowedKey((string) $value, $category)) {
                    $fail('Kolom tidak dikenal. Muat ulang halaman lalu coba lagi.');
                }
            }],
            'fields.*.type' => ['required', Rule::in(array_keys(DocumentRequestField::TYPES))],
            'fields.*.label' => 'required|string|max:100',
            'fields.*.help' => 'nullable|string|max:300',
            'fields.*.placeholder' => 'nullable|string|max:200',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.options' => 'nullable|string|max:5000',
            'fields.*.min_length' => 'nullable|integer|min:1|max:'.DocumentRequestField::TEXTAREA_LIMIT,
            'fields.*.max_length' => 'nullable|integer|min:1|max:'.DocumentRequestField::TEXTAREA_LIMIT,
            'fields.*.extensions' => 'nullable|array',
            // Satu centang = satu kelompok jenis file (mis. "doc,docx"); disaring ke daftar yang dikenal di extensions().
            'fields.*.extensions.*' => 'string|max:100',
            'fields.*.max_mb' => 'nullable|integer|min:1|max:'.DocumentRequestField::MAX_MB,
            'fields.*.max_files' => 'nullable|integer|min:1|max:'.DocumentRequestField::MAX_FILES,
            'fields.*.show_template' => 'nullable|boolean',
        ], [], [
            'fields' => 'kolom',
            'fields.*.label' => 'label kolom',
            'fields.*.help' => 'keterangan',
            'fields.*.placeholder' => 'contoh isian',
            'fields.*.options' => 'pilihan',
            'fields.*.min_length' => 'minimal karakter',
            'fields.*.max_length' => 'maksimal karakter',
            'fields.*.max_mb' => 'ukuran maksimal',
            'fields.*.max_files' => 'jumlah file',
        ]);

        // Urutan baris mengikuti urutan di form (kunci array bisa acak karena baris baru).
        $rows = array_values($validated['fields']);
        $keys = array_values(array_filter(array_column($rows, 'key')));
        if (count($keys) !== count(array_unique($keys))) {
            throw ValidationException::withMessages(['fields' => 'Ada kolom ganda. Muat ulang halaman lalu coba lagi.']);
        }

        foreach ($rows as $index => $row) {
            $this->checkRow($row, $index + 1);
        }

        DB::transaction(function () use ($category, $rows, $keys) {
            $category->requestFields()->delete();

            foreach ($rows as $sort => $row) {
                $key = $row['key'] ?? null;
                if (! filled($key)) {
                    do {
                        $key = 'f_'.Str::lower(Str::random(8));
                    } while (in_array($key, $keys, true));
                    $keys[] = $key;
                }

                // Kolom bawaan tetap memakai tipenya (data lama dan OD Report bergantung padanya).
                $type = DocumentRequestField::BUILTIN[$key] ?? $row['type'];
                $isText = in_array($type, [DocumentRequestField::TYPE_TEXT, DocumentRequestField::TYPE_TEXTAREA], true);
                $isFile = $type === DocumentRequestField::TYPE_FILE;

                $category->requestFields()->create([
                    'key' => $key,
                    'type' => $type,
                    'label' => trim($row['label']),
                    'help' => filled($row['help'] ?? null) ? trim($row['help']) : null,
                    'placeholder' => $isText && filled($row['placeholder'] ?? null) ? trim($row['placeholder']) : null,
                    'required' => (bool) ($row['required'] ?? false),
                    'options' => $type === DocumentRequestField::TYPE_CHOICE ? self::options($row['options'] ?? '') : null,
                    'min_length' => $isText ? ($row['min_length'] ?? null) : null,
                    'max_length' => $isText ? ($row['max_length'] ?? null) : null,
                    'extensions' => $isFile ? self::extensions($row['extensions'] ?? []) : null,
                    'max_mb' => $isFile ? ($row['max_mb'] ?? 10) : null,
                    'max_files' => $isFile ? ($row['max_files'] ?? 1) : null,
                    'show_template' => $isFile && (bool) ($row['show_template'] ?? false),
                    'sort' => $sort + 1,
                ]);
            }
        });

        return back()->with('success', "Form pengajuan {$category->code} disimpan.");
    }

    /** Salin kolom dari kategori lain (menimpa pengaturan kategori ini). */
    public function copy(Request $request, DocumentCategory $category): RedirectResponse
    {
        $source = DocumentCategory::findOrFail($request->validate([
            'source' => ['required', 'integer', Rule::exists('document_categories', 'id'), Rule::notIn([$category->getKey()])],
        ], ['source.not_in' => 'Pilih kategori lain sebagai sumber.'], ['source' => 'kategori sumber'])['source']);

        // Ambil kolom sumber lebih dulu (bisa kolom bawaan yang belum tersimpan), baru ganti kolom kategori ini.
        $fields = DocumentRequestForm::fields($source)->values();

        DB::transaction(function () use ($category, $fields) {
            $category->requestFields()->delete();
            foreach ($fields as $index => $field) {
                $category->requestFields()->create([
                    ...$field->only(['key', 'type', 'label', 'help', 'placeholder', 'options', 'min_length', 'max_length', 'extensions', 'max_mb', 'max_files']),
                    'required' => (bool) $field->required,
                    'show_template' => (bool) $field->show_template,
                    'sort' => $index + 1,
                ]);
            }
        });

        return back()->with('success', "Kolom form {$source->code} disalin ke {$category->code}.");
    }

    /** Ganti atau hapus file template kategori langsung dari halaman Form Pengajuan. */
    public function template(Request $request, DocumentCategory $category, DocumentCategoryService $categories): RedirectResponse
    {
        $data = $request->validate([
            'template' => [Rule::requiredIf(! $request->boolean('remove')), 'nullable', ...DocumentCategory::TEMPLATE_RULES],
            'remove' => ['nullable', 'boolean'],
        ], [], ['template' => 'file template']);

        $categories->replaceTemplate($category, $request->boolean('remove') ? null : ($data['template'] ?? null));

        return back()->with('success', $request->boolean('remove') ? 'File template dihapus.' : 'File template disimpan.');
    }

    /** Hapus pengaturan sehingga kategori kembali memakai kolom bawaan. */
    public function reset(DocumentCategory $category): RedirectResponse
    {
        $category->requestFields()->delete();

        return back()->with('success', 'Form pengajuan dikembalikan ke bawaan.');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function checkRow(array $row, int $number): void
    {
        $type = DocumentRequestField::BUILTIN[$row['key'] ?? ''] ?? $row['type'];
        $label = '"'.trim((string) $row['label']).'"';

        if ($type === DocumentRequestField::TYPE_CHOICE) {
            $maxOption = DocumentRequestField::optionLimit((string) ($row['key'] ?? ''));
            $tooLong = collect(preg_split('/\r\n|\r|\n/', (string) ($row['options'] ?? '')))->first(fn ($option) => mb_strlen(trim((string) $option)) > $maxOption);
            if ($tooLong !== null) {
                throw ValidationException::withMessages(['fields' => "Kolom {$label}: setiap pilihan maksimal {$maxOption} karakter."]);
            }
            $options = self::options($row['options'] ?? '');
            if (count($options) < 2) {
                throw ValidationException::withMessages(['fields' => "Kolom {$label}: tulis minimal 2 pilihan, satu per baris."]);
            }
            if (count($options) > DocumentRequestField::MAX_OPTIONS) {
                throw ValidationException::withMessages(['fields' => "Kolom {$label}: maksimal ".DocumentRequestField::MAX_OPTIONS.' pilihan.']);
            }
        }

        if ($type === DocumentRequestField::TYPE_FILE && self::extensions($row['extensions'] ?? []) === []) {
            throw ValidationException::withMessages(['fields' => "Kolom {$label}: pilih minimal satu jenis file."]);
        }

        $min = (int) ($row['min_length'] ?? 0);
        $max = (int) ($row['max_length'] ?? 0);
        if ($min && $max && $min > $max) {
            throw ValidationException::withMessages(['fields' => "Kolom {$label}: minimal karakter tidak boleh lebih dari maksimal."]);
        }
        if ($type === DocumentRequestField::TYPE_TEXT && max($min, $max) > DocumentRequestField::TEXT_LIMIT) {
            throw ValidationException::withMessages(['fields' => "Kolom {$label}: jawaban singkat maksimal ".DocumentRequestField::TEXT_LIMIT.' karakter.']);
        }
    }

    /**
     * @return list<string>
     */
    private static function options(string $text): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($option) => trim((string) $option))
            ->filter(fn ($option) => $option !== '')
            ->unique()->values()->all();
    }

    /**
     * @param  array<int, string>  $chosen
     * @return list<string>
     */
    private static function extensions(array $chosen): array
    {
        // Nilai centang berisi satu kelompok jenis file ("doc,docx"); jpg dan jpeg selalu berpasangan.
        $chosen = collect($chosen)->flatMap(fn ($value) => explode(',', strtolower((string) $value)))->all();
        if (in_array('jpg', $chosen, true) || in_array('jpeg', $chosen, true)) {
            $chosen = [...$chosen, 'jpg', 'jpeg'];
        }

        return array_values(array_intersect(DocumentRequestField::allExtensions(), $chosen));
    }
}
