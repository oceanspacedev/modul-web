<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel Approval Dokumen: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Pencarian, filter,
 * dan urutan dijalankan di database.
 *
 * Approval Dokumen sengaja tidak menampilkan PIC: dokumen milik orang yang menambahkannya.
 *
 * Parameter versi sebelumnya (status, jenis, dan sort new/old/open) tetap dipakai supaya tautan yang sudah tersimpan
 * berlaku.
 */
final class OdDocumentTable extends DataTable
{
    public const KEY = 'approval-dokumen';

    protected const DEFAULT_SORT = 'diajukan';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'judul' => ['label' => 'Dokumen', 'icon' => 'fas fa-file-signature', 'visible' => true, 'locked' => true],
        // Status paling sering diubah dari daftar ini, jadi letaknya tepat setelah nama dokumen.
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true, 'sort' => 'stage'],
        'jenis' => ['label' => 'Jenis', 'icon' => 'fas fa-folder', 'visible' => true],
        'badan_usaha' => ['label' => 'Badan usaha', 'icon' => 'fas fa-briefcase', 'visible' => true],
        'permintaan' => ['label' => 'Permintaan', 'icon' => 'fas fa-hashtag', 'visible' => true],
        'tahap' => ['label' => 'Tahap', 'icon' => 'fas fa-stream'],
        'prioritas' => ['label' => 'Prioritas', 'icon' => 'fas fa-flag', 'sort' => 'rank'],
        'diajukan' => ['label' => 'Diajukan', 'icon' => 'fas fa-calendar-alt', 'visible' => true, 'sort' => 'date'],
        'selesai' => ['label' => 'Selesai', 'icon' => 'fas fa-calendar-check', 'sort' => 'date'],
        'aktivitas' => ['label' => 'Aktivitas', 'icon' => 'fas fa-tasks', 'sort' => 'number'],
        'catatan' => ['label' => 'Catatan', 'icon' => 'fas fa-sticky-note', 'visible' => true],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-history', 'sort' => 'date'],
    ];

    /** Nilai Urutkan versi lama (dropdown): Terbaru, Terlama, Belum selesai dulu. */
    protected const LEGACY_SORTS = [
        'new' => ['diajukan', 'desc'],
        'old' => ['diajukan', 'asc'],
        'open' => ['status', 'asc'],
    ];

    protected const FILTERS = [
        'status' => ['label' => 'Status', 'column' => 'status'],
        'jenis' => ['label' => 'Jenis', 'column' => 'jenis'],
        'badan_usaha' => ['label' => 'Badan usaha', 'column' => 'badan_usaha'],
        'prioritas' => ['label' => 'Prioritas', 'column' => 'prioritas'],
        'asal' => ['label' => 'Asal', 'column' => 'permintaan'],
        'diajukan' => ['label' => 'Diajukan', 'column' => 'diajukan', 'type' => 'date'],
    ];

    /**
     * @param  Builder<OdDocument>  $documents  dokumen yang boleh dilihat user
     * @param  Collection<int, OdDocumentStatus>  $statuses  berurutan seperti alurnya
     * @param  Collection<int, DocumentCategory>  $categories
     */
    public function __construct(Request $request, private Builder $documents, Collection $statuses, Collection $categories)
    {
        parent::__construct($request, [
            'status' => $statuses->pluck('name', 'id')->all(),
            'jenis' => $categories->mapWithKeys(fn (DocumentCategory $category) => [$category->code => $category->code])->all(),
            'badan_usaha' => self::choices($documents->clone()->toBase()->reorder()->distinct()->orderBy('badan_usaha')->pluck('badan_usaha')),
            'prioritas' => array_combine(OdDocument::PRIORITAS, OdDocument::PRIORITAS),
            'asal' => ['permintaan' => 'Dari permintaan', 'langsung' => 'Ditambahkan langsung'],
        ]);
    }

    /** @return LengthAwarePaginator<int, OdDocument> */
    public function rows(): LengthAwarePaginator
    {
        $query = $this->filtered();
        $this->orderRows($query);

        return $this->paginate($query);
    }

    /**
     * Jumlah dokumen per status menurut pencarian dan filter lain (tanpa filter Status), untuk tab di atas tabel.
     *
     * @return Collection<int, int>
     */
    public function statusCounts(): Collection
    {
        // select() mengganti kolom bawaan query (od_documents.* dan hitungan aktivitas), yang tidak boleh ikut di GROUP BY.
        return $this->filtered(withStatus: false)->toBase()
            ->select('od_document_status_id')->selectRaw('count(*) as total')->groupBy('od_document_status_id')->pluck('total', 'od_document_status_id');
    }

    /** Tautan tab status: null untuk Semua. Filter lain dan urutan tetap. */
    public function statusUrl(?int $status): string
    {
        return $this->url(['status' => $status === null ? null : (string) $status]);
    }

    public function activeStatus(): ?int
    {
        return isset($this->active['status']) ? (int) $this->active['status'] : null;
    }

    /** @return Builder<OdDocument> */
    private function filtered(bool $withStatus = true): Builder
    {
        $active = $this->active;

        $query = $this->documents->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where('od_documents.title', 'like', '%'.$this->search.'%'))
            ->when($withStatus ? ($active['status'] ?? null) : null, fn (Builder $query, string $id) => $query->where('od_documents.od_document_status_id', (int) $id))
            ->when($active['jenis'] ?? null, fn (Builder $query, string $jenis) => $query->where('od_documents.jenis', $jenis))
            ->when($active['badan_usaha'] ?? null, fn (Builder $query, string $company) => $query->where('od_documents.badan_usaha', $company))
            ->when($active['prioritas'] ?? null, fn (Builder $query, string $priority) => $query->where('od_documents.prioritas', $priority))
            ->when($active['asal'] ?? null, fn (Builder $query, string $origin) => $origin === 'permintaan'
                ? $query->whereNotNull('od_documents.document_request_id')
                : $query->whereNull('od_documents.document_request_id'));

        $this->whereInRange($query, 'diajukan', 'od_documents.submitted_at');

        return $query;
    }

    /**
     * Urutkan menurut kolom yang dipilih. Data kosong selalu di bawah; nilai yang sama diurutkan dari yang terbaru
     * diajukan.
     *
     * @param  Builder<OdDocument>  $query
     */
    private function orderRows(Builder $query): void
    {
        match ($this->sort) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'aktivitas' => $query->orderBy('activities_count', $this->direction),
            'diajukan' => $query->orderBy('od_documents.submitted_at', $this->direction)->orderBy('od_documents.id', $this->direction),
            'prioritas' => $this->orderBlanksLast($query, DB::query()->selectRaw(self::priorityRankSql(), OdDocument::PRIORITAS), text: false),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'jenis' => 'od_documents.jenis',
                'badan_usaha' => 'od_documents.badan_usaha',
                'permintaan' => DB::table('document_requests')->select('document_requests.code')->whereColumn('document_requests.id', 'od_documents.document_request_id'),
                'tahap' => 'od_documents.stage',
                'selesai' => 'od_documents.received_at',
                'catatan' => 'od_documents.catatan',
                // Urutan status mengikuti alurnya, jadi yang belum selesai lebih dulu.
                'status' => DB::table('od_document_statuses')->select('od_document_statuses.sort')->whereColumn('od_document_statuses.id', 'od_documents.od_document_status_id'),
                'diperbarui' => 'od_documents.updated_at',
                default => 'od_documents.title',
            }),
        };

        $query->orderByDesc('od_documents.submitted_at')->orderByDesc('od_documents.id');
    }

    /** Peringkat prioritas mengikuti urutan OdDocument::PRIORITAS (yang paling mendesak lebih dulu). */
    private static function priorityRankSql(): string
    {
        $cases = collect(OdDocument::PRIORITAS)->keys()->map(fn (int $rank) => "when ? then {$rank}")->implode(' ');

        return "case od_documents.prioritas {$cases} end";
    }
}
