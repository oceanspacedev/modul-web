<?php

namespace App\Models;

use App\Support\DocumentBuilderContent;
use App\Support\DocumentBuilderTemplates;
use App\Support\JobDescription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Dokumen Builder: draf dokumen yang disusun tim OD lewat form bertahap (dibantu AI) lalu diedit per bagian.
 * Bentuk isinya mengikuti template kategorinya (DocumentBuilderTemplates).
 */
class DocumentDraft extends Model
{
    use SoftDeletes;

    /** Jenis file sumber yang bisa dibaca AI (unggahan sendiri maupun lampiran permintaan). */
    public const SOURCE_EXTENSIONS = ['docx', 'pdf', 'txt'];

    /** Unggahan file sumber milik draf; file lain (mis. lampiran permintaan) tidak pernah dihapus dari draf. */
    public const SOURCE_DIRECTORY = 'dokumen-builder/sumber';

    public const LOGO_DIRECTORY = 'dokumen-builder/logo';

    /** Penanda tangan jobdesk (kolom nama) => jabatan bawaan bila belum ada yang bisa dibawa dari badan usaha yang sama. */
    public const SIGNERS = ['acknowledged_by' => 'Assistant Human Capital Manager', 'approved_by' => 'Chief Executive Officer'];

    protected $guarded = ['id'];

    protected $hidden = ['ai_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'content' => 'array',
            'effective_date' => 'date',
            'is_leader' => 'boolean',
        ];
    }

    /** @return BelongsTo<DocumentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Item Permintaan Dokumen asal draf ini (bila dibuat dari permintaan).
     *
     * @return BelongsTo<OdDocument, $this>
     */
    public function odDocument(): BelongsTo
    {
        return $this->belongsTo(OdDocument::class);
    }

    /**
     * Isi awal form builder dari satu item Permintaan Dokumen. Data hanya diisikan ke langkah yang ada (langkah bisa
     * sudah diubah OD Leader); sisanya tetap sampai ke AI lewat requestContext().
     *
     * @param  array{key: string, questions: list<array{key: string}>}  $template
     * @return array<string, string>
     */
    public static function prefillFrom(OdDocument $process, array $template): array
    {
        $purposeKey = match ($template['key']) {
            'SE' => 'background',
            'MEMO' => 'message',
            'JD' => 'purpose',
            'IK' => 'activity',
            default => 'objective',
        };
        $toolsKey = $template['key'] === 'IK' ? 'equipment' : 'tools';

        $values = [
            'title' => $process->title,
            'department' => $process->documentRequest?->departemen,
            $purposeKey => $process->tujuan,
            $toolsKey => $process->shownSistem(),
        ];

        $keys = array_column($template['questions'], 'key');

        return collect($values)
            ->only($keys)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '')
            ->all();
    }

    /**
     * Data permintaan yang ikut dikirim ke AI sebagai konteks (butuh relasi odDocument.documentRequest).
     *
     * @return array<string, string>
     */
    public function requestContext(): array
    {
        $process = $this->odDocument;
        $request = $process?->documentRequest;

        if (! $request) {
            return [];
        }

        return array_filter([
            'Kode permintaan' => $request->code,
            'Pemohon' => $request->jabatan ? "{$request->nama} ({$request->jabatan})" : $request->nama,
            'Divisi / departemen' => collect([$request->divisi, $request->departemen])->filter()->implode(' / '),
            'Atasan pemohon' => $request->atasan,
            'Judul yang diminta' => $process->title,
            'Tujuan menurut pemohon' => $process->tujuan,
            'Sistem / alat yang dipakai' => $process->shownSistem(),
            // Kolom tambahan dari Form Pengajuan, satu baris per isian (label boleh sama dengan kolom lain).
            'Isian lain dari pemohon' => collect($process->extraAnswers())->map(fn (array $answer) => "{$answer['label']}: {$answer['value']}")->implode("\n"),
            'Prioritas' => $process->prioritas,
            'Catatan tim OD' => $request->catatan_admin,
        ], fn ($value) => filled($value));
    }

    /**
     * Leader melihat semua draf, Staff hanya draf buatannya sendiri.
     *
     * @param  Builder<DocumentDraft>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('Manage:OdReport')) {
            $query->where('user_id', $user->getKey());
        }
    }

    public function canBeManagedBy(User $user): bool
    {
        return $user->can('Manage:OdReport') || $this->user_id === $user->getKey();
    }

    /** Template kategori draf ini (butuh relasi category). */
    public function template(): array
    {
        return DocumentBuilderTemplates::for($this->category);
    }

    /**
     * Bagian template yang berlaku untuk level jabatan draf ini: tanpa bagian khusus Leader ke atas bila jabatannya
     * Staff. Dipakai AI dan semua keluaran; editor tetap memuat semua bagian supaya poinnya tidak hilang saat level
     * jabatan diganti.
     *
     * @return list<array{key: string, label: string, type: string, hint: string}>
     */
    public function visibleSections(): array
    {
        return array_values(array_filter(
            $this->template()['sections'],
            fn (array $section) => $this->is_leader || empty($section['leader_only'])
        ));
    }

    /**
     * Logo dan penanda tangan terakhir dari draf berkategori sama milik badan usaha yang sama, supaya cukup diisi sekali
     * per perusahaan. Nama dan jabatan selalu diambil dari draf yang sama, supaya tidak tertukar.
     *
     * @return array<string, string|null>
     */
    public static function letterheadFor(DocumentCategory $category, ?string $company): array
    {
        $latest = fn (string $column): ?self => blank($company) ? null : self::query()
            ->where('document_category_id', $category->id)
            ->where('company', $company)
            ->where($column, '!=', '')
            ->latest('id')
            ->first();

        $letterhead = ['logo_path' => $latest('logo_path')?->logo_path];

        foreach (self::SIGNERS as $signer => $defaultTitle) {
            $signed = $latest($signer) ?? $latest("{$signer}_title");
            $letterhead[$signer] = $signed?->{$signer};
            $letterhead["{$signer}_title"] = $signed?->{"{$signer}_title"} ?: $defaultTitle;
        }

        return $letterhead;
    }

    /**
     * Kop yang masih kosong di draf ini, diisi dari letterheadFor(). Penanda tangan yang nama atau jabatannya sudah
     * diisi tidak diubah.
     *
     * @return array<string, string|null>
     */
    public function missingLetterhead(?string $company): array
    {
        $filled = array_filter([
            'logo_path' => filled($this->logo_path),
            ...collect(self::SIGNERS)->flatMap(function (string $title, string $signer) {
                $signed = filled($this->{$signer}) || filled($this->{"{$signer}_title"});

                return [$signer => $signed, "{$signer}_title" => $signed];
            }),
        ]);

        return array_diff_key(self::letterheadFor($this->category, $company), $filled);
    }

    /**
     * Jawaban form untuk Susun Ulang. Isian yang juga ada di editor mengikuti yang terakhir disimpan di sana.
     *
     * @return array<string, string|null>
     */
    public function formAnswers(): array
    {
        return [
            ...$this->answers ?? [],
            'title' => $this->title,
            'department' => $this->department,
            ...(DocumentBuilderTemplates::isJobdesk($this->template()) ? Arr::only($this->content ?? [], JobDescription::IDENTITY) : []),
        ];
    }

    /**
     * Isi dokumen yang selalu lengkap sesuai bagian template, termasuk bagian yang masih kosong.
     *
     * @return array<string, mixed>
     */
    public function sections(): array
    {
        return DocumentBuilderContent::normalize($this->template()['sections'], $this->content ?? []);
    }

    /** Lepas file sumber dari draf. Hanya unggahan milik draf yang dihapus; lampiran permintaan tetap milik permintaannya. */
    public function dropSource(): void
    {
        self::deleteUploadedSource($this->source_path);
        $this->update(['source_path' => null, 'source_name' => null]);
    }

    public static function deleteUploadedSource(?string $path): void
    {
        if ($path && str_starts_with($path, self::SOURCE_DIRECTORY.'/')) {
            Storage::delete($path);
        }
    }

    /** Atasan dan Bawahan Langsung jobdesk sudah terisi dari form, jadi belum berarti dokumennya tersusun. */
    public function hasContent(): bool
    {
        return ! DocumentBuilderContent::isEmpty(Arr::except($this->sections(), JobDescription::IDENTITY));
    }

    /** Nama file unduhan tanpa ekstensi, mis. "SOP - Inspeksi HSE Lapangan", atau "Jobdesk_Admin_Gudang" untuk Job Description. */
    public function fileBaseName(): string
    {
        if (DocumentBuilderTemplates::isJobdesk($this->template())) {
            return 'Jobdesk_'.(trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $this->title), '_') ?: 'Dokumen');
        }

        $name = preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $this->category->code.' - '.$this->title);

        return trim(mb_substr(preg_replace('/\s+/', ' ', $name), 0, 120));
    }
}
