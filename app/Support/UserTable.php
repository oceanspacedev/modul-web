<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel User (Pengaturan → User), sama seperti Permintaan Masuk: satu kolom satu data, kolom yang tampil dipilih
 * pengguna (lihat DataTable). Karyawannya bisa ribuan, jadi pencarian, filter, dan urutan dijalankan di database.
 *
 * Halaman lain menautkan filternya: jumlah karyawan di master Jabatan (jabatan_id) dan jumlah pengguna di
 * Peran & Hak Akses (role_id).
 */
final class UserTable extends DataTable
{
    public const KEY = 'user';

    protected const DEFAULT_SORT = 'nama';

    protected const DEFAULT_DIRECTION = 'asc';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama lengkap', 'icon' => 'fas fa-user', 'visible' => true, 'locked' => true],
        'username' => ['label' => 'Username', 'icon' => 'fas fa-at', 'visible' => true],
        'id_karyawan' => ['label' => 'ID karyawan', 'icon' => 'fas fa-id-card', 'visible' => true],
        'no_hp' => ['label' => 'No. HP', 'icon' => 'fas fa-phone', 'visible' => true],
        'email' => ['label' => 'Email', 'icon' => 'fas fa-envelope', 'visible' => true],
        'divisi' => ['label' => 'Divisi', 'icon' => 'fas fa-sitemap', 'visible' => true],
        'area' => ['label' => 'Area', 'icon' => 'fas fa-map-marker-alt', 'visible' => true],
        'jabatan' => ['label' => 'Jabatan', 'icon' => 'fas fa-id-badge', 'visible' => true, 'sort' => 'rank'],
        'posisi' => ['label' => 'Posisi', 'icon' => 'fas fa-briefcase', 'visible' => true],
        'approval' => ['label' => 'Approval line', 'icon' => 'fas fa-user-tie', 'visible' => true],
        // Satu pengguna bisa memegang beberapa peran, jadi tidak bisa diurutkan.
        'peran' => ['label' => 'Peran', 'icon' => 'fas fa-user-shield', 'visible' => true, 'sortable' => false],
        // Hanya berarti untuk Super Admin dan Admin (karyawan lain kosong), jadi tidak tampil dan tidak bisa diurutkan.
        'cakupan' => ['label' => 'Cakupan badan usaha', 'icon' => 'fas fa-globe-asia', 'sortable' => false],
        'terakhir_aktif' => ['label' => 'Terakhir aktif', 'icon' => 'fas fa-clock', 'visible' => true, 'sort' => 'date'],
        'ditambahkan' => ['label' => 'Ditambahkan', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'area_id' => ['label' => 'Area', 'column' => 'area'],
        'divisi_id' => ['label' => 'Divisi', 'column' => 'divisi'],
        'jabatan_id' => ['label' => 'Jabatan', 'column' => 'jabatan'],
        'position_id' => ['label' => 'Posisi', 'column' => 'posisi'],
        'role_id' => ['label' => 'Peran', 'column' => 'peran'],
        'approval_id' => ['label' => 'Approval line', 'column' => 'approval'],
    ];

    /** Tab Semua/Arsip tetap terbuka saat mencari. */
    protected const KEEP = ['tab'];

    /**
     * @param  Builder<User>  $users  user yang boleh dilihat, sudah dibatasi tab (aktif atau arsip) dan memuat relasi tampilannya
     * @param  Collection<int, Area>  $areas
     * @param  Collection<int, Divisi>  $divisis
     * @param  Collection<int, Jabatan>  $jabatans
     * @param  Collection<int, Role>  $roles
     * @param  Collection<int, Position>  $positions
     * @param  Collection<int, User>  $approvers  atasan dari user yang boleh dilihat
     */
    public function __construct(
        Request $request,
        private Builder $users,
        Collection $areas,
        Collection $divisis,
        Collection $jabatans,
        Collection $roles,
        Collection $positions,
        Collection $approvers,
    ) {
        parent::__construct($request, [
            'area_id' => $areas->pluck('name', 'id')->all(),
            'divisi_id' => $divisis->pluck('name', 'id')->all(),
            'jabatan_id' => $jabatans->pluck('name', 'id')->all(),
            'position_id' => $positions->pluck('name', 'id')->all(),
            'role_id' => $roles->pluck('name', 'id')->all(),
            'approval_id' => $approvers->pluck('nama_lengkap', 'id')->all(),
        ]);
    }

    /** @return LengthAwarePaginator<int, User> */
    public function rows(): LengthAwarePaginator
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';

        $query = $this->users->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('users.nama_lengkap', 'like', $search)
                ->orWhere('users.username', 'like', $search)
                ->orWhere('users.employee_id', 'like', $search)
                ->orWhere('users.email', 'like', $search)
                ->orWhere('users.no_hp', 'like', $search)))
            ->when($active['area_id'] ?? null, fn (Builder $query, string $id) => $query->where('users.area_id', (int) $id))
            ->when($active['divisi_id'] ?? null, fn (Builder $query, string $id) => $query->where('users.divisi_id', (int) $id))
            ->when($active['position_id'] ?? null, fn (Builder $query, string $id) => $query->where('users.position_id', (int) $id))
            ->when($active['jabatan_id'] ?? null, fn (Builder $query, string $id) => $query->where('users.jabatan_id', (int) $id))
            ->when($active['approval_id'] ?? null, fn (Builder $query, string $id) => $query->where('users.approval_id', (int) $id))
            ->when($active['role_id'] ?? null, fn (Builder $query, string $id) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey((int) $id)));

        $this->orderRows($query);

        return $this->paginate($query);
    }

    /**
     * Urutkan menurut kolom yang dipilih. Data kosong selalu di bawah apa pun arahnya; nilai yang sama diurutkan menurut
     * nama, lalu id supaya urutan antarhalaman tetap.
     *
     * @param  Builder<User>  $query
     */
    private function orderRows(Builder $query): void
    {
        // Jabatan: "naik" berarti level tertinggi dulu.
        $direction = self::sortTypeOf($this->sort) === 'rank' ? ($this->direction === 'asc' ? 'desc' : 'asc') : $this->direction;

        $this->orderBlanksLast($query, $this->sortExpression($this->sort), $direction);
        $query->orderBy('users.nama_lengkap')->orderBy('users.id');
    }

    /** Kolom atau subquery yang diurutkan untuk tiap kolom tabel. */
    private function sortExpression(string $column): QueryBuilder|string
    {
        return match ($column) {
            'username' => 'users.username',
            'id_karyawan' => 'users.employee_id',
            'no_hp' => 'users.no_hp',
            'email' => 'users.email',
            // Lewat model supaya divisi/posisi yang sudah dihapus terbaca kosong, sama seperti di tabel.
            'divisi' => Divisi::query()->select('divisis.name')->whereColumn('divisis.id', 'users.divisi_id')->toBase(),
            'area' => Area::query()->select('areas.name')->whereColumn('areas.id', 'users.area_id')->toBase(),
            'posisi' => Position::query()->select('positions.name')->whereColumn('positions.id', 'users.position_id')->toBase(),
            'jabatan' => Jabatan::query()->select('jabatans.level')->whereColumn('jabatans.id', 'users.jabatan_id')->toBase(),
            'approval' => DB::table('users as approvers')->select('approvers.nama_lengkap')
                ->whereColumn('approvers.id', 'users.approval_id')->whereNull('approvers.deleted_at'),
            'terakhir_aktif' => 'users.last_seen',
            'ditambahkan' => 'users.created_at',
            default => 'users.nama_lengkap',
        };
    }
}
