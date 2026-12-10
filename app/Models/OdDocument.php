<?php

namespace App\Models;

use App\Support\StorageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\MimeTypes;

/**
 * Dokumen yang ditangani tim OD. jenis = kode Kategori Dokumen. Dokumen manual dicatat di Approval Dokumen. Dokumen dari
 * Permintaan Dokumen adalah satu "proses" pengajuan dan hanya diurus di Permintaan Masuk: punya document_request_id,
 * tujuan (uraian), prioritas, sistem, lampiran, dan stage yang terlihat pemohon (REQUEST_STAGES, sama untuk semua
 * kategori). Tahap terakhir dan status bertipe done selalu berjalan bersama (lihat applyStage() dan applyStatus()).
 */
class OdDocument extends Model
{
    use SoftDeletes;

    /** Saran isian badan usaha (bebas diketik). */
    public const BADAN_USAHA = ['CV CS', 'CV CS AUTO EV', 'CV TOP', 'PT SMI', 'PT MSI', 'PT CSN', 'RISM'];

    public const PRIORITAS = ['Urgent', 'High', 'Medium', 'Low'];

    public const STAGE_CANCELLED = 'Dibatalkan';

    /** Dokumen yang ditolak tim OD dari Permintaan Masuk (status batal + alasan penolakan). */
    public const STAGE_REJECTED = 'Ditolak';

    public const REJECT_REASON_MAX = 500;

    public const STAGE_RECEIVED = 'Pengajuan diterima';

    public const STAGE_PROGRESS = 'On Progress';

    public const STAGE_DONE = 'Selesai';

    /**
     * Status dokumen dari Permintaan Dokumen, sama untuk semua kategori dan terlihat apa adanya oleh pemohon. Dokumen
     * OD lain memakai tahapan kategorinya.
     */
    public const REQUEST_STAGES = [self::STAGE_RECEIVED, self::STAGE_PROGRESS, self::STAGE_DONE];

    /** Keterangan pengajuan untuk kategori bertemplate (mis. Jobdesk). */
    public const JENIS_PENGAJUAN = ['Baru', 'Revisi'];

    /** File dokumen rilis: PDF atau Office, maks 50 MB. */
    public const FILE_RULES = ['file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx', 'max:51200'];

    public const FILE_REQUIRED_MESSAGE = 'Unggah file dokumen sebelum rilis.';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'date',
            'received_at' => 'date',
            'rejected_at' => 'datetime',
            'answers' => 'array',
        ];
    }

    /** Sistem/alat yang dipakai, kosong untuk kategori yang tidak menanyakannya (mis. SOP, termasuk data lama). */
    public function shownSistem(): ?string
    {
        return DocumentCategory::withoutSistem($this->jenis) ? null : $this->sistem;
    }

    /**
     * Jawaban kolom tambahan dari form Permintaan Dokumen (Form Pengajuan kategori), beserta label saat diisi.
     *
     * @return list<array{label: string, value: string}>
     */
    public function extraAnswers(): array
    {
        // Bentuk sekarang: daftar [{key, label, value}]; objek berkunci {key: {label, value}} juga tetap terbaca.
        return collect((array) $this->answers)
            ->filter(fn ($answer) => is_array($answer))
            ->map(fn (array $answer) => ['label' => (string) ($answer['label'] ?? ''), 'value' => (string) ($answer['value'] ?? '')])
            ->filter(fn (array $answer) => $answer['value'] !== '')
            ->values()->all();
    }

    /** @return BelongsTo<OdDocumentStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(OdDocumentStatus::class, 'od_document_status_id');
    }

    /** @return BelongsTo<DocumentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'jenis', 'code');
    }

    /** @return BelongsTo<User, $this> */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id')->withTrashed();
    }

    /** @return BelongsTo<DocumentRequest, $this> */
    public function documentRequest(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class);
    }

    /**
     * Draf Dokumen Builder yang disusun dari item permintaan ini.
     *
     * @return HasOne<DocumentDraft, $this>
     */
    public function builderDraft(): HasOne
    {
        return $this->hasOne(DocumentDraft::class)->latest('id');
    }

    /** @return HasMany<OdDocumentAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(OdDocumentAttachment::class)->orderBy('id');
    }

    /** @return HasMany<OdActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(OdActivity::class);
    }

    /**
     * Leader melihat semua dokumen, Staff hanya dokumen yang PIC-nya dia.
     *
     * @param  Builder<OdDocument>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('manage-od-report')) {
            $query->where('pic_user_id', $user->getKey());
        }
    }

    /**
     * Dokumen yang dicatat manual (bukan dari Permintaan Dokumen): isi halaman Approval Dokumen.
     *
     * @param  Builder<OdDocument>  $query
     */
    public function scopeManual(Builder $query): void
    {
        $query->whereNull('document_request_id');
    }

    public function canBeEditedBy(User $user): bool
    {
        return $user->can('manage-od-report') || $this->pic_user_id === $user->getKey();
    }

    public function isFromRequest(): bool
    {
        return $this->document_request_id !== null;
    }

    /**
     * Dokumen dari permintaan memakai tiga status tetap; dokumen lain memakai tahapan kategorinya.
     *
     * @return list<string>
     */
    public function stageNames(): array
    {
        return $this->isFromRequest() ? self::REQUEST_STAGES : ($this->category?->stageNames() ?? []);
    }

    public function firstStage(): ?string
    {
        return $this->stageNames()[0] ?? null;
    }

    /** Tahap terakhir = rilis. */
    public function finalStage(): ?string
    {
        $stages = $this->stageNames();

        return $stages ? end($stages) : null;
    }

    public function hasFile(): bool
    {
        return filled($this->file_path);
    }

    /** Dokumen dari permintaan harus punya file sebelum dirilis (file dikirim ke pemohon). */
    public function needsFileToRelease(): bool
    {
        return $this->isFromRequest() && ! $this->hasFile();
    }

    /**
     * Link file untuk pemohon (WhatsApp dan halaman lacak). Bertanda tangan dan tanpa kedaluwarsa, jadi hanya link
     * yang dibuat aplikasi yang bisa dibuka.
     */
    public function fileLink(): ?string
    {
        return $this->hasFile() ? URL::signedRoute('document-request.file', ['document' => $this->getKey()]) : null;
    }

    /**
     * File sebagai lampiran WhatsApp. URL harus bisa diunduh gateway: URL sementara 1 hari untuk S3, selain itu link
     * bertanda tangan aplikasi.
     *
     * @return array{url: string, filename: string, mime_type: string, caption: string}|null
     */
    public function whatsAppAttachment(): ?array
    {
        if (! $this->hasFile()) {
            return null;
        }

        $extension = strtolower(pathinfo($this->file_path, PATHINFO_EXTENSION));

        return [
            'url' => Storage::disk()->providesTemporaryUrls() ? StorageUrl::for($this->file_path, 24 * 60) : $this->fileLink(),
            'filename' => $this->file_name ?: basename($this->file_path),
            'mime_type' => MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? 'application/octet-stream',
            'caption' => "File dokumen: {$this->title}",
        ];
    }

    public function stageIndex(): int
    {
        $index = array_search($this->stage, $this->stageNames(), true);

        return $index === false ? 0 : $index;
    }

    /** Sudah di tahap terakhir kategorinya (rilis). */
    public function isReleased(): bool
    {
        return $this->stage !== null && $this->stage === $this->finalStage();
    }

    /** Ditolak dari Permintaan Masuk dan belum dibuka kembali. */
    public function isRejected(): bool
    {
        return $this->rejected_at !== null && (bool) $this->status?->isCancel();
    }

    /** Dokumen dari pengajuan yang masih berjalan: belum rilis, belum batal atau ditolak. */
    public function canBeRejected(): bool
    {
        return $this->isFromRequest() && ! $this->isReleased() && ! $this->status?->isCancel();
    }

    /** Dokumen dari pengajuan yang ditolak atau dibatalkan: bisa diproses lagi dari Permintaan Masuk. */
    public function canBeReopened(): bool
    {
        return $this->isFromRequest() && (bool) $this->status?->isCancel();
    }

    /** Tolak dokumen: statusnya menjadi batal, alasannya disimpan untuk pemohon. */
    public function reject(string $reason): void
    {
        $this->status()->associate(OdDocumentStatus::forCancel());
        $this->rejected_at = now();
        $this->reject_reason = $reason;
    }

    /**
     * Tahap yang dilihat pemohon: dokumen yang ditolak tampil sebagai "Ditolak", yang statusnya batal sebagai
     * "Dibatalkan".
     */
    public function publicStage(): string
    {
        if ($this->status?->isCancel()) {
            return $this->isRejected() ? self::STAGE_REJECTED : self::STAGE_CANCELLED;
        }

        return $this->stage ?? $this->firstStage() ?? '-';
    }

    /**
     * Ubah tahap. Tahap terakhir = status selesai; keluar dari tahap terakhir mengembalikan status ke berjalan.
     */
    public function applyStage(string $stage): void
    {
        $this->stage = $stage;

        if ($this->isReleased()) {
            if (! $this->status?->isDone() && ($done = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE))) {
                $this->status()->associate($done);
            }
            $this->received_at ??= today();
        } elseif ($this->status?->isDone() && ($open = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN))) {
            $this->status()->associate($open);
            $this->received_at = null;
        }
    }

    /**
     * Ubah status dokumen. Untuk dokumen dari pengajuan, status selesai = tahap terakhir dan sebaliknya.
     */
    public function applyStatus(OdDocumentStatus $status): void
    {
        $this->status()->associate($status);
        $stages = $this->stageNames();

        // Status selain batal membuka kembali dokumen yang ditolak.
        if (! $status->isCancel()) {
            $this->rejected_at = null;
            $this->reject_reason = null;
        }

        if ($status->isDone()) {
            $this->received_at ??= today();
            if ($this->isFromRequest() && $stages) {
                $this->stage = end($stages);
            }
        } else {
            $this->received_at = null;
            if ($this->isFromRequest() && $this->isReleased()) {
                $this->stage = $stages[count($stages) - 2] ?? $stages[0];
            }
        }
    }
}
