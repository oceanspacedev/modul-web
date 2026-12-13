<?php

namespace App\Support\Access;

use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessService;
use Illuminate\Support\Collection;

/**
 * Aturan pemberian peran ke pengguna, dipakai form pengguna dan halaman anggota peran supaya keduanya selalu sama:
 *
 * - Setiap pengguna memegang minimal satu peran.
 * - Peran Super Admin dan Admin hanya diberikan atau dicabut Super Admin.
 * - Selalu tersisa minimal satu Super Admin, dan Super Admin tidak bisa mencabut perannya sendiri.
 */
final class RoleAssignment
{
    /**
     * Peran yang boleh dipilih actor, peran sistem lebih dulu.
     *
     * @return Collection<int, Role>
     */
    public static function assignableBy(User $actor): Collection
    {
        return Role::query()->where('guard_name', PermissionCatalog::GUARD)->orderBy('name')->get()
            ->reject(fn (Role $role) => $role->isAdminRole() && ! $actor->isSuperAdmin())
            ->sortBy(fn (Role $role) => ($position = array_search($role->name, Role::SYSTEM, true)) === false ? count(Role::SYSTEM) : $position)
            ->values();
    }

    /**
     * Alasan actor tidak boleh menjadikan $roles sebagai peran $target (null = boleh). $target null berarti
     * pengguna baru.
     *
     * @param  Collection<int, Role>  $roles
     */
    public static function violation(User $actor, ?User $target, Collection $roles): ?string
    {
        if ($roles->isEmpty()) {
            return 'Pilih minimal satu peran.';
        }

        $current = $target?->exists ? $target->roles->pluck('name') : collect();
        $next = $roles->pluck('name');
        $changedAdminRoles = $current->diff($next)->merge($next->diff($current))->intersect(Role::ADMIN_ROLES);

        if ($changedAdminRoles->isNotEmpty() && ! $actor->isSuperAdmin()) {
            return 'Peran Super Admin dan Admin hanya dapat diberikan atau dicabut oleh Super Admin.';
        }

        if ($current->contains(Role::SUPER_ADMIN) && ! $next->contains(Role::SUPER_ADMIN)) {
            if ($actor->is($target)) {
                return 'Anda tidak dapat mencabut peran Super Admin dari akun Anda sendiri.';
            }

            if (! DataAccessService::anotherGlobalAdminExists($target)) {
                return 'Minimal harus ada satu Super Admin. Jadikan pengguna lain Super Admin terlebih dahulu.';
            }
        }

        return null;
    }

    /**
     * Pasang peran. Admin baru tanpa badan usaha dibatasi ke badan usahanya sendiri (fail closed), dan pilihan badan
     * usaha dihapus begitu peran Admin dicabut supaya tidak aktif lagi diam-diam di kemudian hari.
     *
     * @param  Collection<int, Role>  $roles
     */
    public static function sync(User $target, Collection $roles): void
    {
        $target->syncRoles($roles);
        $target->unsetRelation('roles');

        if ($target->hasRole(Role::ADMIN)) {
            $target->grantOwnAreaAccess();
        } else {
            $target->dataAccessAreas()->detach();
            $target->unsetRelation('dataAccessAreas');
        }

        DataAccessService::clearMemo();
    }
}
