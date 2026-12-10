<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\OdDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel Kategori Dokumen: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Pencarian,
 * filter, dan urutan dijalankan di database. Tanpa urutan pilihan, kategori tampil menurut urutannya di form pengajuan.
 */
final class DocumentCategoryTable extends DataTable
{
    public const KEY = 'kategori-dokumen';

    protected const COLUMNS = [
        'kode' => ['label' => 'Kode', 'icon' => 'fas fa-hashtag', 'visible' => true, 'locked' => true],
        'nama' => ['label' => 'Nama kategori', 'icon' => 'fas fa-tag', 'visible' => true],
        'tahapan' => ['label' => 'Tahapan', 'icon' => 'fas fa-stream', 'visible' => true, 'sortable' => false],
        'jumlah_tahap' => ['label' => 'Jumlah tahap', 'icon' => 'fas fa-list-ol', 'sort' => 'number'],
        'pic' => ['label' => 'PIC bawaan', 'icon' => 'fas fa-user-check', 'visible' => true],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true],
        'observasi' => ['label' => 'Perlu observasi', 'icon' => 'fas fa-binoculars'],
        'contoh' => ['label' => 'File contoh', 'icon' => 'fas fa-paperclip', 'sortable' => false],
        'dokumen' => ['label' => 'Dokumen', 'icon' => 'fas fa-file-signature', 'visible' => true, 'sort' => 'number'],
        'permintaan' => ['label' => 'Permintaan', 'icon' => 'fas fa-inbox', 'visible' => true, 'sort' => 'number'],
        'draf' => ['label' => 'Draf builder', 'icon' => 'fas fa-magic', 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'status' => ['label' => 'Status', 'column' => 'status'],
        'pic' => ['label' => 'PIC bawaan', 'column' => 'pic'],
        'observasi' => ['label' => 'Perlu observasi', 'column' => 'observasi'],
        'pemakaian' => ['label' => 'Pemakaian', 'column' => 'dokumen'],
    ];

    /**
     * @param  Builder<DocumentCategory>  $categories  sudah memuat relasi tampilannya
     * @param  Collection<int, User>  $pics  PIC yang dipakai kategori
     */
    public function __construct(Request $request, private Builder $categories, Collection $pics)
    {
        parent::__construct($request, [
            'status' => ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'],
            'pic' => $pics->pluck('nama_lengkap', 'id')->all(),
            'observasi' => ['ya' => 'Perlu observasi', 'tidak' => 'Tanpa observasi'],
            'pemakaian' => ['dipakai' => 'Sudah dipakai', 'belum' => 'Belum dipakai'],
        ]);
    }

    /**
     * Kategori berikut jumlah pemakaiannya (documents_total, document_requests_count, drafts_total) dan jumlah
     * tahapnya (stages_count). Sumber pemakaian sama dengan DocumentCategory::usageCounts().
     *
     * @return LengthAwarePaginator<int, DocumentCategory>
     */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';

        $query = $this->categories->clone()
            ->withCount(['stages', 'documentRequests' => fn (Builder $requests) => $requests->withTrashed()])
            ->addSelect(['documents_total' => self::documents(), 'drafts_total' => self::drafts()])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('document_categories.code', 'like', $search)
                ->orWhere('document_categories.name', 'like', $search)
                ->orWhereHas('pic', fn (Builder $pic) => $pic->where('nama_lengkap', 'like', $search))
                ->orWhereHas('stages', fn (Builder $stage) => $stage->where('name', 'like', $search))))
            ->when($active['status'] ?? null, fn (Builder $query, string $status) => $query->where('document_categories.is_active', $status === 'aktif'))
            ->when($active['pic'] ?? null, fn (Builder $query, string $id) => $query->where('document_categories.pic_user_id', (int) $id))
            ->when($active['observasi'] ?? null, fn (Builder $query, string $state) => $query->where('document_categories.needs_observation', $state === 'ya'))
            ->when($active['pemakaian'] ?? null, fn (Builder $query, string $state) => $query->where(fn (Builder $used) => $state === 'dipakai'
                ? $used->whereExists(self::documents(count: false))->orWhereExists(self::drafts(count: false))
                    ->orWhereHas('documentRequests', fn (Builder $requests) => $requests->withTrashed())
                : $used->whereNotExists(self::documents(count: false))->whereNotExists(self::drafts(count: false))
                    ->whereDoesntHave('documentRequests', fn (Builder $requests) => $requests->withTrashed())));

        match ($this->sort) {
            // Hasil hitungan: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'jumlah_tahap' => $query->orderBy('stages_count', $this->direction),
            'permintaan' => $query->orderBy('document_requests_count', $this->direction),
            'dokumen' => $query->orderBy('documents_total', $this->direction),
            'draf' => $query->orderBy('drafts_total', $this->direction),
            'status' => $query->orderBy('document_categories.is_active', $this->direction === 'asc' ? 'desc' : 'asc'),
            'observasi' => $query->orderBy('document_categories.needs_observation', $this->direction === 'asc' ? 'desc' : 'asc'),
            'kode' => $this->orderBlanksLast($query, 'document_categories.code'),
            'nama' => $this->orderBlanksLast($query, 'document_categories.name'),
            'pic' => $this->orderBlanksLast($query, DB::table('users as pics')->select('pics.nama_lengkap')
                ->whereColumn('pics.id', 'document_categories.pic_user_id')),
            'ditambahkan' => $this->orderBlanksLast($query, 'document_categories.created_at'),
            default => null,
        };

        return $this->paginate($query->orderBy('document_categories.sort')->orderBy('document_categories.id'));
    }

    /** Dokumen Approval Dokumen (termasuk yang dihapus) berjenis kode kategori ini. */
    private static function documents(bool $count = true): QueryBuilder
    {
        $query = OdDocument::withTrashed()->whereColumn('od_documents.jenis', 'document_categories.code')->toBase();

        return $count ? $query->selectRaw('count(*)') : $query->selectRaw('1');
    }

    /** Draf Dokumen Builder (termasuk yang dihapus) di kategori ini. */
    private static function drafts(bool $count = true): QueryBuilder
    {
        $query = DocumentDraft::withTrashed()->whereColumn('document_drafts.document_category_id', 'document_categories.id')->toBase();

        return $count ? $query->selectRaw('count(*)') : $query->selectRaw('1');
    }
}
