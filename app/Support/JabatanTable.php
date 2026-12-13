<?php

namespace App\Support;

use App\Models\Jabatan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Tabel Jabatan (master data): nama, level grade, kewajiban approval line, dan jumlah karyawannya. Lihat DataTable.
 * Urutan bawaan: level tertinggi dulu.
 */
final class JabatanTable extends DataTable
{
    public const KEY = 'jabatan';

    protected const DEFAULT_SORT = 'level';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama jabatan', 'icon' => 'fas fa-id-badge', 'visible' => true, 'locked' => true],
        'level' => ['label' => 'Level', 'icon' => 'fas fa-layer-group', 'visible' => true, 'sort' => 'rank'],
        'approval' => ['label' => 'Approval line', 'icon' => 'fas fa-user-tie', 'visible' => true, 'sortable' => false],
        'karyawan' => ['label' => 'Jumlah karyawan', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'karyawan' => ['label' => 'Karyawan', 'column' => 'karyawan'],
        'approval' => ['label' => 'Approval line', 'column' => 'approval'],
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request, [
            'karyawan' => ['ada' => 'Sudah ada karyawan', 'kosong' => 'Belum ada karyawan'],
            'approval' => ['wajib' => 'Wajib approval line', 'bebas' => 'Tidak wajib'],
        ]);
    }

    /** @return LengthAwarePaginator<int, Jabatan> */
    public function rows(): LengthAwarePaginator
    {
        $query = Jabatan::query()
            ->withCount('users')
            ->when($this->search !== '', fn (Builder $query) => $query->where('jabatans.name', 'like', '%'.$this->search.'%'))
            ->when($this->active['karyawan'] ?? null, fn (Builder $query, string $state) => $state === 'ada' ? $query->has('users') : $query->doesntHave('users'))
            ->when($this->active['approval'] ?? null, fn (Builder $query, string $state) => $query->where('jabatans.requires_approval', $state === 'wajib'));

        match ($this->sort) {
            'nama' => $query->orderBy('jabatans.name', $this->direction),
            'karyawan' => $query->orderBy('users_count', $this->direction),
            'ditambahkan' => $this->orderBlanksLast($query, 'jabatans.created_at'),
            // "Naik" berarti level tertinggi dulu.
            default => $this->orderBlanksLast($query, 'jabatans.level', $this->direction === 'asc' ? 'desc' : 'asc'),
        };

        return $this->paginate($query->orderBy('jabatans.name')->orderBy('jabatans.id'));
    }
}
