<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Console\Command;

/**
 * Padanan `shield:super-admin`: menjadikan satu pengguna Super Admin dari terminal, untuk instalasi baru atau saat
 * tidak ada lagi Super Admin yang bisa masuk. Peran lain yang sudah dipegangnya tetap.
 */
class MakeSuperAdminCommand extends Command
{
    protected $signature = 'access:super-admin {user : Username, ID karyawan, atau id pengguna}';

    protected $description = 'Jadikan seorang pengguna Super Admin';

    public function handle(): int
    {
        $key = (string) $this->argument('user');

        $user = User::query()->where('username', $key)->orWhere('employee_id', $key)->first()
            ?? (ctype_digit($key) ? User::find((int) $key) : null);

        if (! $user) {
            $this->error("Pengguna \"{$key}\" tidak ditemukan (pengguna yang diarsipkan tidak dicari).");

            return self::FAILURE;
        }

        $user->assignRole(Role::findOrCreate(Role::SUPER_ADMIN, PermissionCatalog::GUARD));
        DataAccessService::clearMemo();

        $this->info("{$user->nama_lengkap} ({$user->username}) sekarang Super Admin.");

        return self::SUCCESS;
    }
}
