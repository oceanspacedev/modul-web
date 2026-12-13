<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Anggota tim OD: user yang diberi akses OD Report lewat perannya (OD Staff, OD Leader, atau peran lain yang
 * membawa hak akses itu). Super Admin dan Admin memang bisa membuka OD Report, tapi peran admin itu sendiri tidak
 * menjadikan mereka anggota tim.
 */
final class OdTeam
{
    /** @return Builder<User> */
    public static function query(): Builder
    {
        $grantsAccess = fn (Builder $q) => $q->whereIn('name', ['Access:OdReport', 'Manage:OdReport']);

        return User::query()
            ->where(fn (Builder $q) => $q
                ->whereHas('permissions', $grantsAccess)
                ->orWhereHas('roles', fn (Builder $r) => $r->whereNotIn('name', Role::ADMIN_ROLES)->whereHas('permissions', $grantsAccess)))
            ->orderBy('nama_lengkap');
    }

    /** @return Collection<int, User> */
    public static function members(): Collection
    {
        return self::query()->with('position')->get();
    }

    /**
     * Teks kolom Posisi di Weekly/Monthly: nama posisi user, atau Organization Development Leader/Staff.
     */
    public static function positionOf(User $user): string
    {
        $position = $user->relationLoaded('position') ? $user->position : $user->position()->first();

        if ($position && filled($position->name)) {
            return $position->name;
        }

        return $user->can('Manage:OdReport') ? 'Organization Development Leader' : 'Organization Development Staff';
    }
}
