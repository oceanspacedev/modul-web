<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Support\Access\PermissionCatalog;
use Illuminate\Console\Command;

/**
 * Padanan `shield:generate`: menyamakan tabel permissions dengan PermissionCatalog dan memastikan peran sistem ada.
 * Aman dijalankan kapan saja, mis. setelah deploy yang menambah hak akses baru. Hak akses peran tidak diubah.
 */
class SyncAccessCommand extends Command
{
    protected $signature = 'access:sync {--prune : Hapus hak akses yang sudah tidak ada di katalog, berikut pemberiannya}';

    protected $description = 'Samakan hak akses di database dengan katalog dan pastikan peran sistem tersedia';

    public function handle(): int
    {
        $result = PermissionCatalog::sync((bool) $this->option('prune'));

        foreach (Role::SYSTEM as $name) {
            Role::findOrCreate($name, PermissionCatalog::GUARD);
        }

        $this->info(count(PermissionCatalog::names()).' hak akses di katalog.');
        $this->line('Ditambahkan: '.($result['created'] === [] ? '-' : implode(', ', $result['created'])));

        if ($this->option('prune')) {
            $this->line('Dihapus: '.($result['pruned'] === [] ? '-' : implode(', ', $result['pruned'])));
        }

        return self::SUCCESS;
    }
}
