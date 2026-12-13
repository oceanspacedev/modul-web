<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jabatan karyawan (role di DnD: STAFF, TEAM LEADER, MANAGER, ...). Jabatan menggambarkan posisi karyawan di
 * perusahaan: dipakai untuk sasaran dokumen dan modul, approval line, dan rekap. Jabatan tidak membawa hak akses;
 * hak akses datang dari peran sistem (lihat Role).
 */
class Jabatan extends Model
{
    public const STAFF = 'STAFF';

    /** Jabatan bawaan DnD beserta level grade-nya. */
    public const BUILT_IN = [
        'ADMIN' => 100,
        'STAFF' => 10,
        'TEAM LEADER' => 20,
        'COORDINATOR' => 30,
        'MANAGER' => 40,
        'CHIEF' => 50,
        'BOD' => 60,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'requires_approval' => 'boolean',
        ];
    }

    /** Nama jabatan bawaan dipakai sinkronisasi DnD dan aturan approval line, jadi tidak boleh diganti atau dihapus. */
    public function isBuiltIn(): bool
    {
        return array_key_exists($this->name, self::BUILT_IN);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function named(string $name): self
    {
        return self::firstOrCreate(['name' => $name], ['level' => self::BUILT_IN[$name] ?? null]);
    }

    public static function staff(): self
    {
        return self::named(self::STAFF);
    }
}
