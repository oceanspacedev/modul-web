<?php

namespace App\Models;

use App\Support\Access\PermissionCatalog;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Peran akses sistem (padanan peran filament-shield di aplikasi lain). Peran menentukan apa yang boleh dilakukan
 * pengguna di aplikasi ini; ia bukan jabatan karyawan (lihat Jabatan). Satu pengguna boleh memegang beberapa peran,
 * dan hak aksesnya adalah gabungan semua perannya.
 */
class Role extends SpatieRole
{
    /** Melewati semua pengecekan hak akses (Gate::before) dan melihat seluruh badan usaha. */
    public const SUPER_ADMIN = 'Super Admin';

    /** Admin badan usaha: hak aksesnya mengikuti peran ini, datanya terbatas pada badan usaha yang dipilih. */
    public const ADMIN = 'Admin';

    /** Peran dasar setiap karyawan (padanan panel_user di filament-shield). */
    public const USER = 'User';

    public const TRAINER = 'Trainer';

    public const OD_STAFF = 'OD Staff';

    public const OD_LEADER = 'OD Leader';

    /**
     * Peran yang namanya dipakai langsung oleh aplikasi (hasRole), jadi tidak boleh diganti nama atau dihapus.
     */
    public const SYSTEM = [self::SUPER_ADMIN, self::ADMIN, self::USER];

    /** Peran yang hanya boleh diberikan, dicabut, atau diubah oleh Super Admin. */
    public const ADMIN_ROLES = [self::SUPER_ADMIN, self::ADMIN];

    /** Keterangan peran bawaan, tampil di daftar dan form Peran. */
    public const DESCRIPTIONS = [
        self::SUPER_ADMIN => 'Memiliki semua hak akses, termasuk yang ditambahkan kemudian, dan melihat seluruh badan usaha.',
        self::ADMIN => 'Admin badan usaha: hak aksesnya diatur di sini, datanya terbatas pada badan usaha yang dipilih di form pengguna.',
        self::USER => 'Peran dasar setiap karyawan. Karyawan baru otomatis mendapat peran ini.',
    ];

    protected static function booted(): void
    {
        static::updating(function (Role $role): void {
            if ($role->isDirty('name') && in_array($role->getOriginal('name'), self::SYSTEM, true)) {
                $role->name = $role->getOriginal('name');
            }
        });

        static::deleting(fn (Role $role): bool => ! $role->isSystem());
    }

    public function isSystem(): bool
    {
        return in_array($this->name, self::SYSTEM, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === self::SUPER_ADMIN;
    }

    /** Peran admin hanya diatur Super Admin (lihat RolePolicy dan StoreUserRequest). */
    public function isAdminRole(): bool
    {
        return in_array($this->name, self::ADMIN_ROLES, true);
    }

    public function description(): ?string
    {
        return self::DESCRIPTIONS[$this->name] ?? null;
    }

    /** Peran dasar; dibuat bila belum ada supaya impor dan sinkronisasi tidak gagal di database yang belum di-seed. */
    public static function default(): self
    {
        return self::findOrCreate(self::USER, PermissionCatalog::GUARD);
    }
}
