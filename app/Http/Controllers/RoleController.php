<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessService;
use App\Support\Access\PermissionCatalog;
use App\Support\Access\RoleAssignment;
use App\Support\RoleMemberTable;
use App\Support\RoleTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Spatie\Permission\PermissionRegistrar;

/**
 * Peran & Hak Akses: peran akses sistem seperti di filament-shield. Peran bukan jabatan karyawan; satu pengguna boleh
 * memegang beberapa peran. Daftar hak aksesnya berasal dari PermissionCatalog.
 *
 * Gate::before meloloskan Super Admin dari RolePolicy, jadi larangan yang juga berlaku untuknya (mengubah peran
 * Super Admin, menghapus peran sistem atau yang masih dipakai) dicek lagi di sini.
 */
#[Authorize('viewAny', Role::class, only: ['index'])]
#[Authorize('view', 'role', only: ['show'])]
#[Authorize('create', Role::class, only: ['create', 'store'])]
#[Authorize('update', 'role', only: ['edit', 'update'])]
#[Authorize('delete', 'role', only: ['destroy'])]
#[Authorize('assign', 'role', only: ['memberCandidates', 'attachMember', 'detachMember'])]
class RoleController extends Controller
{
    private const SUPER_ADMIN_LOCKED = 'Peran Super Admin selalu memiliki semua hak akses, jadi tidak perlu dan tidak dapat diubah.';

    public function index(Request $request): View
    {
        $table = new RoleTable($request);

        return view('setting.role.index', [
            'title' => 'Peran & Hak Akses',
            'active' => 'setting',
            'table' => $table,
            'roles' => $table->rows(),
            'totalPermissions' => count(PermissionCatalog::names()),
        ]);
    }

    public function create(Request $request): View
    {
        // "Duplikat": form peran baru yang sudah terisi hak akses peran lain.
        $source = $request->filled('dari') ? Role::query()->whereKey($request->integer('dari'))->first() : null;
        if ($source && $request->user()->cannot('view', $source)) {
            $source = null;
        }

        return view('setting.role.create', [
            'title' => 'Tambah Peran',
            'active' => 'setting',
            'role' => new Role,
            'source' => $source,
            'granted' => $source ? $this->grantedNames($source) : [],
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = DB::transaction(function () use ($request): Role {
            $role = Role::create(['name' => $request->validated('name'), 'guard_name' => PermissionCatalog::GUARD]);
            $this->savePermissions($role, $request->permissions());

            return $role;
        });

        return to_route('roles.show', $role)->with('success', "Peran {$role->name} berhasil dibuat.");
    }

    public function show(Request $request, Role $role): View
    {
        $table = new RoleMemberTable($request, $role, $request->user());

        return view('setting.role.show', [
            'title' => 'Peran: '.$role->name,
            'active' => 'setting',
            'role' => $role,
            'granted' => $this->grantedNames($role),
            'totalPermissions' => count(PermissionCatalog::names()),
            'table' => $table,
            'members' => $table->rows(),
        ]);
    }

    public function edit(Role $role): View|RedirectResponse
    {
        if ($role->isSuperAdmin()) {
            return to_route('roles.show', $role)->with('info', self::SUPER_ADMIN_LOCKED);
        }

        return view('setting.role.edit', [
            'title' => 'Edit Peran: '.$role->name,
            'active' => 'setting',
            'role' => $role,
            'granted' => $this->grantedNames($role),
        ]);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        if ($role->isSuperAdmin()) {
            return to_route('roles.show', $role)->with('error', self::SUPER_ADMIN_LOCKED);
        }

        // Nama peran sistem dipakai langsung oleh aplikasi, jadi tidak boleh diganti.
        if ($role->isSystem() && $request->validated('name') !== $role->name) {
            return back()->withInput()->with('error', "Nama peran sistem {$role->name} tidak dapat diubah.");
        }

        DB::transaction(function () use ($request, $role): void {
            $role->update(['name' => $request->validated('name')]);
            $this->savePermissions($role, $request->permissions());
            // Tercatat sebagai diperbarui walau hanya hak aksesnya yang berubah.
            $role->touch();
        });

        return to_route('roles.show', $role)->with('success', "Peran {$role->name} berhasil diperbarui.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($reason = $this->undeletable($role)) {
            return back()->with('error', $reason);
        }

        $name = $role->name;
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return to_route('roles.index')->with('success', "Peran {$name} berhasil dihapus.");
    }

    /**
     * Hapus beberapa peran sekaligus. Yang tidak boleh dihapus dilewati dan disebutkan.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Pilih minimal satu peran.']);

        $deleted = 0;
        $skipped = [];

        foreach (Role::query()->whereIn('id', $data['ids'])->orderBy('name')->get() as $role) {
            if ($request->user()->cannot('delete', $role) || $this->undeletable($role)) {
                $skipped[] = $role->name;

                continue;
            }

            $role->delete();
            $deleted++;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $message = "{$deleted} peran dihapus.";
        if ($skipped !== []) {
            $message .= ' Dilewati karena peran sistem atau masih dipegang pengguna: '.implode(', ', $skipped).'.';
        }

        return to_route('roles.index')->with($deleted > 0 ? 'success' : 'error', $message);
    }

    /**
     * Pengguna yang bisa ditambahkan ke peran ini, untuk kotak cari di halaman detail peran.
     */
    public function memberCandidates(Request $request, Role $role): JsonResponse
    {
        $search = trim((string) $request->query('q'));

        $users = DataAccessService::scopeVisibleUsers(User::query(), $request->user())
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereKey($role->getKey()))
            // Akun admin hanya dikelola Super Admin (lihat UserPolicy).
            ->when(! $request->user()->isSuperAdmin(), fn (Builder $query) => $query->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('name', Role::ADMIN_ROLES)))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('nama_lengkap', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")
                ->orWhere('employee_id', 'like', "%{$search}%")))
            ->with('divisi')
            ->orderBy('nama_lengkap')
            ->limit(20)
            ->get();

        return response()->json([
            'results' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'text' => $user->nama_lengkap.' ('.$user->username.')'.($user->divisi ? ' · '.$user->divisi->name : ''),
            ])->all(),
        ]);
    }

    public function attachMember(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ], [], ['user_id' => 'pengguna']);

        $user = User::with('roles')->findOrFail($data['user_id']);
        Gate::authorize('update', $user);

        if ($user->hasRole($role)) {
            return back()->with('info', "{$user->nama_lengkap} sudah memegang peran {$role->name}.");
        }

        return $this->changeRoles($request, $user, $user->roles->push($role), "{$user->nama_lengkap} ditambahkan ke peran {$role->name}.".(
            $role->name === Role::ADMIN ? ' Badan usaha yang dikelolanya bisa diatur di form pengguna.' : ''
        ));
    }

    public function detachMember(Request $request, Role $role, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $user->load('roles');
        $remaining = $user->roles->reject(fn (Role $held) => $held->is($role))->values();

        // Peran terakhirnya dicabut: kembali ke peran dasar supaya tetap bisa masuk seperti karyawan biasa.
        if ($remaining->isEmpty() && $role->name !== Role::USER) {
            $remaining = collect([Role::default()]);
        }

        return $this->changeRoles($request, $user, $remaining, "{$user->nama_lengkap} dikeluarkan dari peran {$role->name}.");
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    private function changeRoles(Request $request, User $user, Collection $roles, string $success): RedirectResponse
    {
        if ($violation = RoleAssignment::violation($request->user(), $user, $roles)) {
            return back()->with('error', $violation);
        }

        RoleAssignment::sync($user, $roles);

        return back()->with('success', $success);
    }

    /**
     * Hak akses yang dicentang di form; Super Admin memiliki semuanya.
     *
     * @return list<string>
     */
    private function grantedNames(Role $role): array
    {
        return $role->isSuperAdmin()
            ? PermissionCatalog::names()
            : $role->permissions()->pluck('name')->intersect(PermissionCatalog::names())->values()->all();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function savePermissions(Role $role, array $permissions): void
    {
        // Seperti filament-shield: baris hak akses dibuat saat pertama kali dipakai.
        PermissionCatalog::sync();

        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function undeletable(Role $role): ?string
    {
        if ($role->isSystem()) {
            return "Peran sistem {$role->name} dipakai langsung oleh aplikasi dan tidak dapat dihapus.";
        }

        // Termasuk pengguna yang diarsipkan: saat diaktifkan lagi mereka tetap harus punya peran.
        $users = $role->users()->withTrashed()->count();

        return $users > 0
            ? "Peran {$role->name} masih dipegang {$users} pengguna. Pindahkan mereka ke peran lain terlebih dahulu."
            : null;
    }
}
