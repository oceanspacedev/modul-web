<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel Dokumen Builder (draf dokumen): satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable).
 * Pencarian, filter, dan urutan dijalankan di database.
 *
 * Parameter filter versi sebelumnya (kategori) tetap dipakai supaya tautan yang sudah tersimpan berlaku.
 */
final class DocumentDraftTable extends DataTable
{
    public const KEY = 'dokumen-builder';

    protected const DEFAULT_SORT = 'diperbarui';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'judul' => ['label' => 'Dokumen', 'icon' => 'fas fa-magic', 'visible' => true, 'locked' => true],
        'kategori' => ['label' => 'Kategori', 'icon' => 'fas fa-folder', 'visible' => true],
        'nomor' => ['label' => 'Nomor dokumen', 'icon' => 'fas fa-hashtag', 'visible' => true],
        'departemen' => ['label' => 'Departemen', 'icon' => 'fas fa-building', 'visible' => true],
        'badan_usaha' => ['label' => 'Badan usaha', 'icon' => 'fas fa-briefcase'],
        'revisi' => ['label' => 'Revisi', 'icon' => 'fas fa-code-branch'],
        'berlaku' => ['label' => 'Tanggal berlaku', 'icon' => 'fas fa-calendar-check', 'sort' => 'date'],
        'disetujui' => ['label' => 'Disetujui oleh', 'icon' => 'fas fa-user-check'],
        'penyusun' => ['label' => 'Penyusun', 'icon' => 'fas fa-user-edit', 'visible' => true],
        'dibuat' => ['label' => 'Dibuat', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-history', 'visible' => true, 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'kategori' => ['label' => 'Kategori', 'column' => 'kategori'],
        'departemen' => ['label' => 'Departemen', 'column' => 'departemen'],
        'penyusun' => ['label' => 'Penyusun', 'column' => 'penyusun'],
        'diperbarui' => ['label' => 'Diperbarui', 'column' => 'diperbarui', 'type' => 'date'],
    ];

    /**
     * @param  Builder<DocumentDraft>  $drafts  draf yang boleh dilihat user, sudah memuat relasi tampilannya
     * @param  Collection<int, DocumentCategory>  $categories
     */
    public function __construct(Request $request, private Builder $drafts, Collection $categories)
    {
        $visible = fn () => $drafts->clone()->toBase()->reorder();

        parent::__construct($request, [
            'kategori' => $categories->mapWithKeys(fn (DocumentCategory $category) => [$category->getKey() => $category->label()])->all(),
            'departemen' => self::choices($visible()->distinct()->orderBy('department')->pluck('department')),
            'penyusun' => User::withTrashed()->whereIn('id', $visible()->whereNotNull('user_id')->select('user_id'))
                ->orderBy('nama_lengkap')->pluck('nama_lengkap', 'id')->all(),
        ]);
    }

    /** @return LengthAwarePaginator<int, DocumentDraft> */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';

        $query = $this->drafts->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('document_drafts.title', 'like', $search)
                ->orWhere('document_drafts.document_number', 'like', $search)
                ->orWhere('document_drafts.department', 'like', $search)))
            ->when($active['kategori'] ?? null, fn (Builder $query, string $id) => $query->where('document_drafts.document_category_id', (int) $id))
            ->when($active['departemen'] ?? null, fn (Builder $query, string $department) => $query->where('document_drafts.department', $department))
            ->when($active['penyusun'] ?? null, fn (Builder $query, string $id) => $query->where('document_drafts.user_id', (int) $id));

        $this->whereInRange($query, 'diperbarui', 'document_drafts.updated_at');

        $this->orderBlanksLast($query, match ($this->sort) {
            'judul' => 'document_drafts.title',
            'kategori' => DB::table('document_categories')->select('document_categories.code')->whereColumn('document_categories.id', 'document_drafts.document_category_id'),
            'nomor' => 'document_drafts.document_number',
            'departemen' => 'document_drafts.department',
            'badan_usaha' => 'document_drafts.company',
            'revisi' => 'document_drafts.revision',
            'berlaku' => 'document_drafts.effective_date',
            'disetujui' => 'document_drafts.approved_by',
            'penyusun' => DB::table('users as authors')->select('authors.nama_lengkap')->whereColumn('authors.id', 'document_drafts.user_id'),
            'dibuat' => 'document_drafts.created_at',
            default => 'document_drafts.updated_at',
        });

        return $this->paginate($query->orderByDesc('document_drafts.updated_at')->orderByDesc('document_drafts.id'));
    }
}
