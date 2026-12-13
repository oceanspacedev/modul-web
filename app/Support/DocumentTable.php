<?php

namespace App\Support;

use App\Models\Divisi;
use App\Models\Document;
use App\Models\DokumenType;
use App\Models\Jabatan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Tabel Dokumen: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Pencarian, filter, dan
 * urutan dijalankan di database.
 *
 * Parameter filter versi sebelumnya (divisi_id, doctype_id) tetap dipakai supaya tautan yang sudah tersimpan berlaku.
 */
final class DocumentTable extends DataTable
{
    public const KEY = 'dokumen';

    /** Nilai filter Jabatan untuk dokumen yang berlaku bagi semua jabatan. */
    public const ALL_JABATAN = 'semua';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama dokumen', 'icon' => 'fas fa-file-alt', 'visible' => true, 'locked' => true],
        'divisi' => ['label' => 'Divisi', 'icon' => 'fas fa-sitemap', 'visible' => true],
        'jabatan' => ['label' => 'Jabatan', 'icon' => 'fas fa-id-badge', 'visible' => true],
        'tipe' => ['label' => 'Tipe dokumen', 'icon' => 'fas fa-tags', 'visible' => true],
        'versi' => ['label' => 'Versi', 'icon' => 'fas fa-code-branch', 'visible' => true, 'sort' => 'number'],
        'kuis' => ['label' => 'Kuis', 'icon' => 'fas fa-question-circle', 'visible' => true, 'sortable' => false],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-history', 'sort' => 'date'],
        'dihapus' => ['label' => 'Dihapus', 'icon' => 'fas fa-trash', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'divisi_id' => ['label' => 'Divisi', 'column' => 'divisi'],
        'jabatan_id' => ['label' => 'Jabatan', 'column' => 'jabatan'],
        'doctype_id' => ['label' => 'Tipe dokumen', 'column' => 'tipe'],
        'status' => ['label' => 'Status', 'column' => 'status'],
        'kuis' => ['label' => 'Kuis', 'column' => 'kuis'],
        'diperbarui' => ['label' => 'Diperbarui', 'column' => 'diperbarui', 'type' => 'date'],
    ];

    /** Tab Dokumen/Terhapus tetap terbuka saat mencari. */
    protected const KEEP = ['tab'];

    /**
     * @param  Builder<Document>  $documents  dokumen yang boleh dilihat, sudah dibatasi tab dan memuat relasi tampilannya
     * @param  Collection<int, Divisi>  $divisis
     * @param  Collection<int, Jabatan>  $jabatans
     * @param  Collection<int, DokumenType>  $doctypes
     */
    public function __construct(Request $request, private Builder $documents, Collection $divisis, Collection $jabatans, Collection $doctypes)
    {
        parent::__construct($request, [
            'divisi_id' => $divisis->pluck('name', 'id')->all(),
            'jabatan_id' => [self::ALL_JABATAN => 'Semua jabatan'] + $jabatans->pluck('name', 'id')->all(),
            'doctype_id' => $doctypes->pluck('name', 'id')->all(),
            'status' => ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'],
            'kuis' => ['ada' => 'Ada kuis', 'tidak' => 'Tanpa kuis'],
        ]);
    }

    /** @return LengthAwarePaginator<int, Document> */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;

        $query = $this->documents->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where('documents.name', 'like', '%'.$this->search.'%'))
            ->when($active['divisi_id'] ?? null, fn (Builder $query, string $id) => $query->where('documents.divisi_id', (int) $id))
            ->when($active['doctype_id'] ?? null, fn (Builder $query, string $id) => $query->where('documents.document_type', (int) $id))
            ->when($active['jabatan_id'] ?? null, fn (Builder $query, string $id) => $id === self::ALL_JABATAN
                ? $query->whereNull('documents.jabatan_id')
                : $query->where('documents.jabatan_id', (int) $id))
            ->when($active['status'] ?? null, fn (Builder $query, string $status) => $query->where('documents.is_active', $status === 'aktif'))
            ->when($active['kuis'] ?? null, fn (Builder $query, string $quiz) => $quiz === 'ada'
                ? $query->hasQuizQuestions()
                : $query->whereNot(fn (Builder $with) => $with->hasQuizQuestions()));

        $this->whereInRange($query, 'diperbarui', 'documents.updated_at');

        match ($this->sort) {
            'versi' => $query->orderBy('documents.version', $this->direction),
            'status' => $query->orderBy('documents.is_active', $this->direction === 'asc' ? 'desc' : 'asc'),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'divisi' => Divisi::query()->select('divisis.name')->whereColumn('divisis.id', 'documents.divisi_id')->toBase(),
                'jabatan' => Jabatan::query()->select('jabatans.name')->whereColumn('jabatans.id', 'documents.jabatan_id')->toBase(),
                'tipe' => DokumenType::query()->select('name')->whereColumn('id', 'documents.document_type')->toBase(),
                'ditambahkan' => 'documents.created_at',
                'diperbarui' => 'documents.updated_at',
                'dihapus' => 'documents.deleted_at',
                default => 'documents.name',
            }),
        };

        return $this->paginate($query->orderBy('documents.name')->orderBy('documents.id'));
    }
}
