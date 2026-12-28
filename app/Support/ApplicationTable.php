<?php

namespace App\Support;

use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Tabel Aplikasi (master data): kode, domain, jumlah video, dan statusnya. Lihat DataTable. */
final class ApplicationTable extends DataTable
{
    public const KEY = 'application';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama aplikasi', 'icon' => 'fas fa-th-large', 'visible' => true, 'locked' => true],
        'kode' => ['label' => 'Kode', 'icon' => 'fas fa-link', 'visible' => true],
        'domain' => ['label' => 'Domain', 'icon' => 'fas fa-globe', 'visible' => true],
        'video' => ['label' => 'Jumlah video', 'icon' => 'fas fa-play-circle', 'visible' => true, 'sort' => 'number'],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-toggle-on', 'visible' => true, 'sortable' => false],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'status' => ['label' => 'Status', 'column' => 'status'],
        'video' => ['label' => 'Video', 'column' => 'video'],
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request, [
            'status' => ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'],
            'video' => ['ada' => 'Sudah ada video', 'kosong' => 'Belum ada video'],
        ]);
    }

    /** @return LengthAwarePaginator<int, Application> */
    public function rows(): LengthAwarePaginator
    {
        $search = '%'.$this->search.'%';

        $query = Application::query()
            ->withCount('videos')
            ->when($this->search !== '', fn (Builder $query) => $query->whereAny(['name', 'code', 'url'], 'like', $search))
            ->when($this->active['status'] ?? null, fn (Builder $query, string $state) => $query->where('is_active', $state === 'aktif'))
            ->when($this->active['video'] ?? null, fn (Builder $query, string $state) => $state === 'ada' ? $query->has('videos') : $query->doesntHave('videos'));

        match ($this->sort) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'video' => $query->orderBy('videos_count', $this->direction),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'kode' => 'applications.code',
                'domain' => 'applications.url',
                'ditambahkan' => 'applications.created_at',
                default => 'applications.name',
            }),
        };

        return $this->paginate($query->orderBy('applications.name')->orderBy('applications.id'));
    }
}
