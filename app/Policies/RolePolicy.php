<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

/**
 * Peran akses sistem. Peran admin (Super Admin, Admin) hanya diubah Super Admin, yang sudah diloloskan Gate::before;
 * larangan yang juga berlaku untuknya (menghapus peran sistem, mengubah Super Admin) dicek lagi di RoleController.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('ViewAny:Role');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->checkPermissionTo('View:Role');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:Role');
    }

    public function update(User $user, Role $role): bool
    {
        return ! $role->isAdminRole() && $user->checkPermissionTo('Update:Role');
    }

    public function delete(User $user, Role $role): bool
    {
        return ! $role->isSystem() && $user->checkPermissionTo('Delete:Role');
    }

    /**
     * Menambah atau mengeluarkan pengguna dari peran ini.
     */
    public function assign(User $user, Role $role): bool
    {
        return ! $role->isAdminRole() && $user->checkPermissionTo('Assign:Role');
    }
}
