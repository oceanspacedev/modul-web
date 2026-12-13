<?php

namespace App\Support;

use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pengguna yang memegang satu peran (halaman detail peran). Hanya menampilkan pengguna yang memang boleh dilihat
 * actor (badan usaha, tim), sama dengan daftar User. Lihat DataTable.
 */
final class RoleMemberTable extends DataTable
{
    public const KEY = 'anggota-peran';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama lengkap', 'icon' => 'fas fa-user', 'visible' => true, 'locked' => true],
        'username' => ['label' => 'Username', 'icon' => 'fas fa-at', 'visible' => true],
        'divisi' => ['label' => 'Divisi', 'icon' => 'fas fa-sitemap', 'visible' => true],
        'jabatan' => ['label' => 'Jabatan', 'icon' => 'fas fa-id-badge', 'visible' => true, 'sort' => 'rank'],
        'peran_lain' => ['label' => 'Peran lain', 'icon' => 'fas fa-user-shield', 'visible' => true, 'sortable' => false],
    ];

    public function __construct(Request $request, private Role $role, private User $actor)
    {
        parent::__construct($request, []);
    }

    /** @return LengthAwarePaginator<int, User> */
    public function rows(): LengthAwarePaginator
    {
        $search = '%'.$this->search.'%';

        $query = DataAccessService::scopeVisibleUsers(User::query(), $this->actor)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereKey($this->role->getKey()))
            ->with(['roles', 'jabatan', 'divisi'])
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('users.nama_lengkap', 'like', $search)
                ->orWhere('users.username', 'like', $search)
                ->orWhere('users.employee_id', 'like', $search)));

        match ($this->sort) {
            'username' => $this->orderBlanksLast($query, 'users.username'),
            'divisi' => $this->orderBlanksLast($query, Divisi::query()->select('divisis.name')->whereColumn('divisis.id', 'users.divisi_id')->toBase()),
            // Jabatan: "naik" berarti level tertinggi dulu.
            'jabatan' => $this->orderBlanksLast(
                $query,
                Jabatan::query()->select('jabatans.level')->whereColumn('jabatans.id', 'users.jabatan_id')->toBase(),
                $this->direction === 'asc' ? 'desc' : 'asc',
            ),
            default => $query->orderBy('users.nama_lengkap', $this->direction),
        };

        return $this->paginate($query->orderBy('users.nama_lengkap')->orderBy('users.id'));
    }
}
