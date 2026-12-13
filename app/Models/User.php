<?php

namespace App\Models;

use App\Services\DataAccessService;
use App\Support\WhatsAppNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;
use Lab404\Impersonate\Models\Impersonate;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['employee_id', 'nama_lengkap', 'username', 'email', 'no_hp', 'password', 'area_id', 'divisi_id', 'position_id', 'jabatan_id', 'approval_id'])]
#[Hidden(['password', 'remember_token', 'created_at', 'updated_at'])]
class User extends Authenticatable
{
    use HasFactory, HasRoles, Impersonate, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        // Setiap karyawan baru mendapat peran dasar (padanan panel_user di filament-shield), dari mana pun ia dibuat:
        // form, impor, maupun sinkronisasi DnD. Form pengguna lalu menggantinya dengan peran yang dipilih.
        static::created(function (User $user): void {
            $user->assignRole(Role::default());
        });

        // Ganti No. HP = ganti nomor login WhatsApp, jadi OTP lama yang belum dipakai tidak berlaku lagi.
        static::updated(function (User $user): void {
            if ($user->wasChanged('no_hp')) {
                LoginOtp::where('user_id', $user->getKey())->where('is_used', false)->update(['expires_at' => now()]);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return Attribute<never, mixed> */
    protected function noHp(): Attribute
    {
        return Attribute::make(
            set: function (mixed $value): ?string {
                if ($value === null || (is_string($value) && trim($value) === '')) {
                    return null;
                }

                if (is_bool($value) || (! is_scalar($value) && ! $value instanceof \Stringable)) {
                    throw new InvalidArgumentException('No. HP tidak valid.');
                }

                $number = WhatsAppNumber::toLocal((string) $value);

                if (! $number) {
                    throw new InvalidArgumentException('No. HP harus berupa nomor WhatsApp Indonesia yang valid.');
                }

                return $number;
            },
        );
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    /**
     * Super Admin atau Admin badan usaha: peran yang membuka akses data per badan usaha (lihat DataAccessService).
     */
    public function isAdmin(): bool
    {
        return $this->hasAnyRole(Role::ADMIN_ROLES);
    }

    /**
     * Super Admin melewati setiap pengecekan hak akses (Gate::before).
     */
    public function isAdministrator(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Halaman awal setelah login: dashboard (izin View:Dashboard atau akses OD Report), atau "Pelatihan Saya" untuk peran tanpa akses dashboard
     * (dashboard akan menolak mereka dengan 403).
     */
    public function homeUrl(): string
    {
        return $this->can('open-dashboard')
            ? route('dashboard')
            : route('training.my-trainings');
    }

    /**
     * Jabatan karyawan di perusahaan (role di DnD). Tidak membawa hak akses; lihat Role untuk peran akses.
     *
     * @return BelongsTo<Jabatan, $this>
     */
    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class);
    }

    public function assignJabatan(Jabatan|string $jabatan): void
    {
        $jabatan = is_string($jabatan) ? Jabatan::named($jabatan) : $jabatan;

        $this->forceFill(['jabatan_id' => $jabatan->getKey()])->save();
        $this->setRelation('jabatan', $jabatan);
    }

    /**
     * Dipakai lab404/laravel-impersonate. Siapa yang boleh dimasuki dicek UserPolicy::impersonate.
     */
    public function canImpersonate(): bool
    {
        return $this->can('Impersonate:User');
    }

    public function canBeImpersonated(): bool
    {
        return ! $this->trashed();
    }

    /**
     * Akses data badan usaha milik karyawan ini (users.area_id) bila belum ada badan usaha yang dipilih. Dipakai saat
     * seseorang menjadi Admin tanpa pilihan badan usaha, supaya cakupannya tidak kosong maupun terlalu luas.
     */
    public function grantOwnAreaAccess(): void
    {
        if (filled($this->area_id) && ! $this->dataAccessAreas()->exists()) {
            $this->dataAccessAreas()->attach((int) $this->area_id);
        }

        $this->unsetRelation('dataAccessAreas');
        DataAccessService::clearMemo();
    }

    public function scopeFilter($query)
    {
        if (request('search')) {
            $search = request('search');
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('employee_id', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('no_hp', 'like', '%'.$search.'%');
            });
        }
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function divisi()
    {
        return $this->belongsTo(Divisi::class);
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * Atasan / approval line.
     *
     * @return BelongsTo<User, $this>
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approval_id');
    }

    /** @return HasMany<User, $this> */
    public function subordinates(): HasMany
    {
        return $this->hasMany(User::class, 'approval_id');
    }

    /**
     * Badan usaha yang datanya boleh diakses pengguna berperan Admin.
     *
     * @return BelongsToMany<Area, $this>
     */
    public function dataAccessAreas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'user_area_access')->withTimestamps();
    }
}
