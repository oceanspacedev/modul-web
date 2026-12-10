<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Divisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel Divisi (master data): satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Pencarian,
 * filter, dan urutan dijalankan di database.
 */
final class DivisiTable extends DataTable
{
    public const KEY = 'divisi';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama divisi', 'icon' => 'fas fa-sitemap', 'visible' => true, 'locked' => true],
        'area' => ['label' => 'Area', 'icon' => 'fas fa-map-marker-alt', 'visible' => true],
        'kepala' => ['label' => 'Kepala divisi', 'icon' => 'fas fa-user-tie', 'visible' => true],
        'karyawan' => ['label' => 'Jumlah karyawan', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'area_id' => ['label' => 'Area', 'column' => 'area'],
        'kepala' => ['label' => 'Kepala divisi', 'column' => 'kepala'],
    ];

    /**
     * @param  Builder<Divisi>  $divisis  sudah memuat relasi dan hitungan tampilannya
     * @param  Collection<int, Area>  $areas
     */
    public function __construct(Request $request, private Builder $divisis, Collection $areas)
    {
        parent::__construct($request, [
            'area_id' => $areas->pluck('name', 'id')->all(),
            'kepala' => ['ada' => 'Sudah ada kepala divisi', 'kosong' => 'Belum ada kepala divisi'],
        ]);
    }

    /** @return LengthAwarePaginator<int, Divisi> */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';

        $query = $this->divisis->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('divisis.name', 'like', $search)
                ->orWhereHas('area', fn (Builder $area) => $area->where('name', 'like', $search))
                ->orWhereHas('manager', fn (Builder $manager) => $manager->where('nama_lengkap', 'like', $search))))
            ->when($active['area_id'] ?? null, fn (Builder $query, string $id) => $query->where('divisis.area_id', (int) $id))
            ->when($active['kepala'] ?? null, fn (Builder $query, string $state) => $state === 'ada' ? $query->has('manager') : $query->doesntHave('manager'));

        match ($this->sort) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'karyawan' => $query->orderBy('users_count', $this->direction),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'area' => Area::query()->select('areas.name')->whereColumn('areas.id', 'divisis.area_id')->toBase(),
                'kepala' => DB::table('users as managers')->select('managers.nama_lengkap')
                    ->whereColumn('managers.id', 'divisis.manager_id')->whereNull('managers.deleted_at'),
                'ditambahkan' => 'divisis.created_at',
                default => 'divisis.name',
            }),
        };

        return $this->paginate($query->orderBy('divisis.name')->orderBy('divisis.id'));
    }
}
