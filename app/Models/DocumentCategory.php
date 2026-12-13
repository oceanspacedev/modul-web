<?php

namespace App\Models;

use App\Support\DocumentRequestForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori Dokumen (IK, JD, SE, MEMO, ...): data master jenis dokumen OD beserta tahapan pengerjaannya. Kode kategori
 * disimpan di od_documents.jenis, jadi kode dikunci begitu dipakai. Tahap terakhir berarti dokumen selesai (rilis).
 */
class DocumentCategory extends Model
{
    /** Kategori yang sistem/alat lamanya tidak ditampilkan lagi (OdDocument::shownSistem()). */
    public const CODES_WITHOUT_SISTEM = ['SOP'];

    /** Kategori cadangan untuk jenis yang tidak dikenal. */
    public const FALLBACK_CODE = 'Dokumen Lainnya';

    /** Tahapan awal kategori baru; bisa diubah setelah dibuat. */
    public const DEFAULT_STAGES = [
        'Diajukan' => 'Pengajuan diterima dan menunggu ditinjau oleh tim Organization Development (OD).',
        'Drafting' => 'Tim OD sedang menyusun draf dokumen.',
        'Proses review PIC' => 'Draf sedang direview oleh PIC. Mohon bantu merespons bila diminta.',
        'Proses review OD Leader' => 'Draf sedang direview oleh OD Leader.',
        'Proses Esign' => 'Dokumen sedang dalam proses tanda tangan elektronik.',
        'Release' => 'Dokumen sudah dirilis dan dapat dicek serta diunduh di cloud dokumen.',
    ];

    public const MIN_STAGES = 2;

    public const MAX_STAGES = 20;

    /** File contoh yang boleh diunggah: dokumen Office, PDF, atau gambar, maks. 20 MB. */
    public const EXAMPLE_RULES = ['file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png', 'max:20480'];

    /** Template pengisian (mis. template Jobdesk): Word, Excel, atau PDF, maks. 10 MB. */
    public const TEMPLATE_RULES = ['file', 'mimes:doc,docx,xls,xlsx,pdf', 'max:10240'];

    /** Contoh bawaan aplikasi, dipakai selama kategorinya belum punya file contoh sendiri. */
    private const BUNDLED_EXAMPLES = ['IK' => 'assets/permintaan-dokumen/contoh-ik.pdf'];

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'needs_observation' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Kolom detail dokumen yang diatur di Form Pengajuan; kosong = kolom bawaan (DocumentRequestForm::defaults()).
     *
     * @return HasMany<DocumentRequestField, $this>
     */
    public function requestFields(): HasMany
    {
        return $this->hasMany(DocumentRequestField::class)->orderBy('sort');
    }

    /** @return HasMany<DocumentCategoryStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(DocumentCategoryStage::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Langkah form Dokumen Builder yang sudah diatur; kosong berarti pakai langkah bawaan.
     *
     * @return HasMany<DocumentBuilderQuestion, $this>
     */
    public function builderQuestions(): HasMany
    {
        return $this->hasMany(DocumentBuilderQuestion::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * PIC bawaan: pengajuan baru kategori ini otomatis di-plot ke salah satunya (lihat nextPic()).
     *
     * @return BelongsToMany<User, $this>
     */
    public function pics(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'document_category_pics')->orderBy('nama_lengkap')->orderBy('users.id');
    }

    /**
     * Nomor WhatsApp pengelola yang dikabari pengajuan baru kategori ini (selain nomor tanpa kategori).
     *
     * @return BelongsToMany<DocumentRequestRecipient, $this>
     */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(DocumentRequestRecipient::class, 'document_category_recipients');
    }

    /** @return HasMany<DocumentRequest, $this> */
    public function documentRequests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class);
    }

    /** @param Builder<DocumentCategory> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /** @param Builder<DocumentCategory> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public static function forCode(?string $code): ?self
    {
        return static::where('code', $code)->first() ?? static::where('code', self::FALLBACK_CODE)->first();
    }

    /** @return list<string> */
    public function stageNames(): array
    {
        return $this->stages->pluck('name')->all();
    }

    public function firstStage(): ?string
    {
        return $this->stages->first()?->name;
    }

    public function finalStage(): ?string
    {
        return $this->stages->last()?->name;
    }

    public function stageDescription(?string $stage): ?string
    {
        return $this->stages->firstWhere('name', $stage)?->description;
    }

    /**
     * PIC untuk pengajuan baru: PIC bawaan yang masih punya akses OD Report. Bila lebih dari satu, bergiliran: yang
     * dokumen pengajuan berjalannya paling sedikit, lalu yang paling lama tidak mendapat pengajuan. Dokumen OD Report
     * milik PIC itu sendiri (bukan dari pengajuan) tidak dihitung; kalau dihitung, anggota tim yang sedang banyak
     * mengerjakan dokumennya sendiri tidak akan pernah kebagian pengajuan.
     */
    public function nextPic(): ?User
    {
        $pics = $this->loadMissing('pics')->pics->filter(fn (User $user) => $user->can('Access:OdReport'))->values();
        if ($pics->count() < 2) {
            return $pics->first();
        }

        $ids = $pics->modelKeys();
        $open = OdDocument::query()->whereIn('pic_user_id', $ids)->whereNotNull('document_request_id')
            ->whereHas('status', fn (Builder $q) => $q->where('type', OdDocumentStatus::TYPE_OPEN))
            ->selectRaw('pic_user_id, count(*) as total')->groupBy('pic_user_id')->pluck('total', 'pic_user_id');
        $lastAssigned = OdDocument::withTrashed()->whereIn('pic_user_id', $ids)->whereNotNull('document_request_id')
            ->selectRaw('pic_user_id, max(id) as last_id')->groupBy('pic_user_id')->pluck('last_id', 'pic_user_id');

        return $pics->sortBy([
            fn (User $a, User $b) => ($open[$a->id] ?? 0) <=> ($open[$b->id] ?? 0),
            fn (User $a, User $b) => ($lastAssigned[$a->id] ?? 0) <=> ($lastAssigned[$b->id] ?? 0),
        ])->first();
    }

    /** Nama PIC bawaan untuk tampilan, mis. "Rizal, Sekar". */
    public function picNames(): string
    {
        return $this->pics->pluck('nama_lengkap')->implode(', ');
    }

    /** Awalan kode tiket: kode kategori bila pendek dan alfanumerik (IK, JD, MEMO), selain itu DOK. */
    public function ticketPrefix(): string
    {
        return preg_match('/^[A-Z0-9]{2,6}$/', $this->code) ? $this->code : 'DOK';
    }

    public function documentsCount(): int
    {
        return OdDocument::withTrashed()->where('jenis', $this->code)->count();
    }

    /**
     * Sumber yang memakai kategori ini: dokumen Approval Dokumen, pengajuan Permintaan Dokumen, dan draf Dokumen
     * Builder. Hanya sumber yang terpakai yang ikut muncul, jadi array kosong berarti kategorinya masih boleh dihapus.
     *
     * @return array<string, int>
     */
    public function usageCounts(): array
    {
        return array_filter([
            'dokumen' => OdDocument::withTrashed()->where('jenis', $this->code)->count(),
            'permintaan' => $this->documentRequests()->withTrashed()->count(),
            'draf builder' => DocumentDraft::withTrashed()->where('document_category_id', $this->getKey())->count(),
        ]);
    }

    /** Ringkasan pemakaian untuk pesan, mis. "3 dokumen, 1 draf builder". */
    public function usageSummary(): string
    {
        return collect($this->usageCounts())->map(fn (int $count, string $label) => "{$count} {$label}")->implode(', ');
    }

    public function isInUse(): bool
    {
        return $this->usageCounts() !== [];
    }

    public function hasUploadedExample(): bool
    {
        return filled($this->example_path);
    }

    public function hasExample(): bool
    {
        return $this->hasUploadedExample() || isset(self::BUNDLED_EXAMPLES[$this->code]);
    }

    public function exampleUrl(): ?string
    {
        return match (true) {
            $this->hasUploadedExample() => route('document-request.example-file', $this),
            isset(self::BUNDLED_EXAMPLES[$this->code]) => asset(self::BUNDLED_EXAMPLES[$this->code]),
            default => null,
        };
    }

    /** Nama file contoh untuk tampilan dan unduhan. */
    public function exampleFileName(): ?string
    {
        return $this->hasUploadedExample()
            ? $this->example_name
            : (isset(self::BUNDLED_EXAMPLES[$this->code]) ? basename(self::BUNDLED_EXAMPLES[$this->code]) : null);
    }

    /** Cara menampilkan contoh di halaman: pdf, image, atau file (hanya unduh). */
    public function exampleViewer(): string
    {
        $path = $this->example_path ?? self::BUNDLED_EXAMPLES[$this->code] ?? '';

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png' => 'image',
            default => 'file',
        };
    }

    /**
     * Kategori bertemplate (mis. Jobdesk): pemohon mengunduh template, mengisinya, lalu mengunggahnya kembali. Detail
     * dokumen cukup judul, keterangan baru/revisi, dan prioritas.
     */
    public function hasTemplate(): bool
    {
        return filled($this->template_path);
    }

    /** Form Permintaan Dokumen kategori ini menanyakan sistem/alat yang dipakai (lihat Form Pengajuan kategori). */
    public function asksSistem(): bool
    {
        return DocumentRequestForm::fields($this)->contains('key', 'sistem');
    }

    public static function withoutSistem(?string $code): bool
    {
        return in_array(strtoupper((string) $code), self::CODES_WITHOUT_SISTEM, true);
    }

    public function label(): string
    {
        return $this->code === $this->name ? $this->name : "{$this->code} · {$this->name}";
    }
}
