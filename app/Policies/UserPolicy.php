<?php

namespace App\Policies;

use App\Models\User;
use App\Services\ApprovalScopeService;
use App\Services\DataAccessService;

/**
 * Hak akses User membuka menu pengguna; cakupan record mengikuti DnD: Super Admin semua karyawan, Admin karyawan di
 * badan usaha yang dipilih untuknya, dan atasan timnya sendiri. Super Admin sudah diloloskan Gate::before.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('ViewAny:User');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:User');
    }

    public function update(User $user, User $model): bool
    {
        return $user->checkPermissionTo('Update:User') && $this->canAccessRecord($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->checkPermissionTo('Delete:User') && $this->canAccessRecord($user, $model) && ! $user->is($model);
    }

    public function restore(User $user, User $model): bool
    {
        return $user->checkPermissionTo('Restore:User') && $this->canAccessRecord($user, $model);
    }

    /**
     * Import, export massal, dan sinkronisasi DnD mencocokkan karyawan lintas badan usaha: khusus Super Admin.
     */
    public function import(User $user): bool
    {
        return DataAccessService::hasGlobalAccess($user);
    }

    /**
     * Hanya Super Admin yang boleh memberi peran Super Admin / Admin atau memilih badan usaha seorang Admin.
     */
    public function manageDataAccess(User $user): bool
    {
        return DataAccessService::hasGlobalAccess($user);
    }

    /**
     * Memilih peran di form pengguna sama dengan memberi hak akses, jadi butuh Assign:Role.
     */
    public function assignRoles(User $user): bool
    {
        return $user->checkPermissionTo('Assign:Role');
    }

    /**
     * Mengubah data login (username, password, No. HP WhatsApp) sama dengan bisa masuk sebagai karyawan itu:
     * Admin badan usaha tidak boleh mengubah login atasan yang timnya berisi karyawan di luar cakupannya.
     */
    public function changeCredentials(User $user, User $model): bool
    {
        if (! $this->update($user, $model)) {
            return false;
        }

        return ! DataAccessService::isAreaScopedAdmin($user) || DataAccessService::coversTeamOf($user, $model);
    }

    /**
     * No. HP adalah login WhatsApp; seperti DnD hanya admin yang boleh mengubahnya.
     */
    public function changePhone(User $user, ?User $model = null): bool
    {
        return DataAccessService::isAdmin($user) && ($model === null || $this->changeCredentials($user, $model));
    }

    /**
     * Masuk sebagai karyawan lain sama dengan memakai loginnya, jadi cakupannya mengikuti changeCredentials.
     * Super Admin diloloskan Gate::before; larangan diri sendiri dan user diarsipkan dicek lagi di controller.
     */
    public function impersonate(User $user, User $model): bool
    {
        return $user->checkPermissionTo('Impersonate:User')
            && ! $user->is($model)
            && ! $model->trashed()
            && $this->changeCredentials($user, $model);
    }

    private function canAccessRecord(User $user, User $model): bool
    {
        // Akun Super Admin dan Admin hanya dikelola Super Admin.
        if ($model->isAdmin()) {
            return false;
        }

        if (DataAccessService::isEmployeeInScope($user, $model)) {
            return true;
        }

        return in_array((int) $model->id, ApprovalScopeService::getManagedUserIdsOneLevelDown((int) $user->id), true);
    }
}
