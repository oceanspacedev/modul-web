<?php

namespace Database\Seeders;

use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Hak akses dari katalog, peran sistem bawaan, dan jabatan bawaan DnD. Aman dijalankan berulang: peran yang sudah
 * punya hak akses dibiarkan (diatur admin dari halaman Peran), hanya peran yang masih kosong diisi bawaannya.
 */
class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        PermissionCatalog::sync();

        Role::findOrCreate(Role::SUPER_ADMIN, PermissionCatalog::GUARD);

        foreach (PermissionCatalog::defaultRolePermissions() as $name => $permissions) {
            $role = Role::findOrCreate($name, PermissionCatalog::GUARD);

            // Admin selalu mengikuti katalog; hak akses baru langsung dimilikinya seperti sebelumnya.
            if ($name === Role::ADMIN || $role->permissions()->doesntExist()) {
                $role->syncPermissions($permissions);
            }
        }

        foreach (Jabatan::BUILT_IN as $name => $level) {
            Jabatan::firstOrCreate(['name' => $name], ['level' => $level]);
        }

        // Setiap user memegang minimal satu peran; yang belum punya mendapat peran dasar.
        User::doesntHave('roles')->each(fn (User $user) => $user->assignRole(Role::USER));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
