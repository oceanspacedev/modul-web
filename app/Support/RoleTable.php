<?php

namespace App\Support;

use App\Models\Role;
use App\Support\Access\PermissionCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Tabel Peran & Hak Akses: nama peran, jumlah hak akses dan pengguna yang memegangnya, serta kapan terakhir diubah.
 * Lihat DataTable. Urutan bawaan menaruh peran sistem (Super Admin, Admin, User) di atas, lalu menurut nama.
 */
final class RoleTable extends DataTable
{
    public const KEY = 'peran';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Peran', 'icon' => 'fas fa-user-shield', 'visible' => true, 'locked' => true],
        'hak_akses' => ['label' => 'Hak akses', 'icon' => 'fas fa-key', 'visible' => true, 'sort' => 'number'],
        'pengguna' => ['label' => 'Pengguna', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-clock', 'visible' => true, 'sort' => 'date'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'jenis' => ['label' => 'Jenis', 'column' => 'nama'],
        'pengguna' => ['label' => 'Pengguna', 'column' => 'pengguna'],
    ];

    public function __construct(Request $request)
    {
        parent::__construct($request, [
            'jenis' => ['sistem' => 'Peran sistem', 'buatan' => 'Peran buatan'],
            'pengguna' => ['ada' => 'Sudah ada pengguna', 'kosong' => 'Belum ada pengguna'],
        ]);
    }

    /** @return LengthAwarePaginator<int, Role> */
    public function rows(): LengthAwarePaginator
    {
        $query = Role::query()
            ->where('roles.guard_name', PermissionCatalog::GUARD)
            ->withCount(['permissions', 'users'])
            ->when($this->search !== '', fn (Builder $query) => $query->where('roles.name', 'like', '%'.$this->search.'%'))
            ->when($this->active['jenis'] ?? null, fn (Builder $query, string $jenis) => $jenis === 'sistem'
                ? $query->whereIn('roles.name', Role::SYSTEM)
                : $query->whereNotIn('roles.name', Role::SYSTEM))
            ->when($this->active['pengguna'] ?? null, fn (Builder $query, string $state) => $state === 'ada' ? $query->has('users') : $query->doesntHave('users'));

        match ($this->sort) {
            // Super Admin memiliki semua hak akses tanpa baris di role_has_permissions.
            'hak_akses' => $query->orderByRaw('case when roles.name = ? then 1 else 0 end '.$this->direction, [Role::SUPER_ADMIN])
                ->orderBy('permissions_count', $this->direction),
            'pengguna' => $query->orderBy('users_count', $this->direction),
            'diperbarui' => $this->orderBlanksLast($query, 'roles.updated_at'),
            'ditambahkan' => $this->orderBlanksLast($query, 'roles.created_at'),
            default => $this->orderByName($query),
        };

        return $this->paginate($query->orderBy('roles.name')->orderBy('roles.id'));
    }

    /**
     * @param  Builder<Role>  $query
     */
    private function orderByName(Builder $query): void
    {
        if ($this->isDefaultSort()) {
            $query->orderByRaw(
                'case roles.name '.implode(' ', array_map(fn (int $position) => "when ? then {$position}", array_keys(Role::SYSTEM))).' else '.count(Role::SYSTEM).' end',
                Role::SYSTEM,
            );
        }

        $query->orderBy('roles.name', $this->direction);
    }
}
