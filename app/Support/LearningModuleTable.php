<?php

namespace App\Support;

use App\Models\Divisi;
use App\Models\LearningModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Tabel Kelola Modul (modul belajar): satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable).
 * Pencarian, filter, dan urutan dijalankan di database.
 */
final class LearningModuleTable extends DataTable
{
    public const KEY = 'modul-belajar';

    /** Nilai filter Divisi sasaran untuk modul yang berlaku bagi semua divisi. */
    public const ALL_DIVISIONS = 'semua';

    protected const DEFAULT_SORT = 'dibuat';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'judul' => ['label' => 'Judul modul', 'icon' => 'fas fa-layer-group', 'visible' => true, 'locked' => true],
        'deskripsi' => ['label' => 'Deskripsi', 'icon' => 'fas fa-align-left'],
        'divisi' => ['label' => 'Divisi sasaran', 'icon' => 'fas fa-sitemap', 'visible' => true, 'sortable' => false],
        'jabatan' => ['label' => 'Jabatan sasaran', 'icon' => 'fas fa-id-badge', 'visible' => true, 'sortable' => false],
        'mode' => ['label' => 'Mode kuis', 'icon' => 'fas fa-gamepad'],
        'materi' => ['label' => 'Materi', 'icon' => 'fas fa-book-open', 'visible' => true, 'sort' => 'number'],
        'soal' => ['label' => 'Soal', 'icon' => 'fas fa-question-circle', 'visible' => true, 'sort' => 'number'],
        'kkm' => ['label' => 'KKM', 'icon' => 'fas fa-bullseye', 'visible' => true, 'sort' => 'number'],
        'peserta' => ['label' => 'Sudah mulai', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true],
        'dibuat' => ['label' => 'Dibuat', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-history', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'status' => ['label' => 'Status', 'column' => 'status'],
        'mode' => ['label' => 'Mode kuis', 'column' => 'mode'],
        'divisi_id' => ['label' => 'Divisi sasaran', 'column' => 'divisi'],
        'dibuat' => ['label' => 'Dibuat', 'column' => 'dibuat', 'type' => 'date'],
    ];

    public const MODE_LABELS = [LearningModule::MODE_FORMAL => 'Formal', LearningModule::MODE_GAME => 'Game'];

    /**
     * @param  Builder<LearningModule>  $modules  modul yang boleh dikelola, sudah memuat relasi dan hitungan tampilannya
     * @param  Collection<int, Divisi>  $divisis
     */
    public function __construct(Request $request, private Builder $modules, Collection $divisis)
    {
        parent::__construct($request, [
            'status' => ['terbit' => 'Dipublikasikan', 'draft' => 'Draft'],
            'mode' => self::MODE_LABELS,
            'divisi_id' => [self::ALL_DIVISIONS => 'Semua divisi'] + $divisis->pluck('name', 'id')->all(),
        ]);
    }

    /** @return LengthAwarePaginator<int, LearningModule> */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;
        $table = $this->modules->getModel()->getTable();

        $query = $this->modules->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where("{$table}.title", 'like', '%'.$this->search.'%')
                ->orWhere("{$table}.description", 'like', '%'.$this->search.'%')))
            ->when($active['status'] ?? null, fn (Builder $query, string $status) => $query->where("{$table}.is_published", $status === 'terbit'))
            ->when($active['mode'] ?? null, fn (Builder $query, string $mode) => $query->where("{$table}.quiz_mode", $mode))
            ->when($active['divisi_id'] ?? null, fn (Builder $query, string $id) => $id === self::ALL_DIVISIONS
                ? $query->doesntHave('divisis')
                : $query->whereHas('divisis', fn (Builder $divisis) => $divisis->whereKey((int) $id)));

        $this->whereInRange($query, 'dibuat', "{$table}.created_at");

        match ($this->sort) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'materi' => $query->orderBy('items_count', $this->direction),
            'soal' => $query->orderBy('questions_count', $this->direction),
            'peserta' => $query->orderBy('participants_count', $this->direction),
            'kkm' => $query->orderBy("{$table}.passing_score", $this->direction),
            // "Naik" berarti yang sudah dipublikasikan lebih dulu.
            'status' => $query->orderBy("{$table}.is_published", $this->direction === 'asc' ? 'desc' : 'asc'),
            'dibuat' => $query->orderBy("{$table}.created_at", $this->direction),
            'diperbarui' => $query->orderBy("{$table}.updated_at", $this->direction),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'deskripsi' => "{$table}.description",
                'mode' => "{$table}.quiz_mode",
                default => "{$table}.title",
            }),
        };

        return $this->paginate($query->orderByDesc("{$table}.created_at")->orderByDesc("{$table}.id"));
    }
}
