<?php

namespace App\Http\Requests;

use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use App\Services\ApprovalLineService;
use App\Services\ApprovalScopeService;
use App\Services\DataAccessService;
use App\Support\Access\PermissionCatalog;
use App\Support\Access\RoleAssignment;
use App\Support\WhatsAppNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Form karyawan: identitas, jabatan & approval line (mengikuti DnD), peran akses sistem, badan usaha seorang Admin,
 * dan login.
 */
class StoreUserRequest extends FormRequest
{
    /**
     * Authorization is handled by UserPolicy on the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * User yang sedang diubah; null saat menambah user baru.
     */
    public function record(): ?User
    {
        return null;
    }

    /** @var Collection<int, Role>|null */
    private ?Collection $selectedRoles = null;

    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('no_hp'));

        $this->merge([
            'employee_id' => filled($this->input('employee_id')) ? trim((string) $this->input('employee_id')) : null,
            'nama_lengkap' => Str::upper(Str::squish((string) $this->input('nama_lengkap'))),
            'username' => Str::lower(trim((string) $this->input('username'))),
            'email' => filled($this->input('email')) ? Str::lower(trim((string) $this->input('email'))) : null,
            'no_hp' => $phone === '' ? null : (WhatsAppNumber::toLocal($phone) ?? $phone),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $record = $this->record();

        $rules = [
            'employee_id' => ['nullable', 'string', 'max:255', Rule::unique('users', 'employee_id')->ignore($record)],
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id'), $this->areaInScope()],
            'divisi_id' => ['required', 'integer', Rule::exists('divisis', 'id')->withoutTrashed()],
            'jabatan_id' => ['required', 'integer', Rule::exists('jabatans', 'id')],
            'position_id' => ['nullable', 'integer', Rule::exists('positions', 'id')->withoutTrashed()],
            'approval_id' => [
                Rule::requiredIf(fn () => (bool) $this->selectedJabatan()?->requires_approval),
                'nullable',
                'integer',
                Rule::exists('users', 'id')->withoutTrashed(),
                $this->validApprover(),
            ],
        ];

        if ($this->canAssignRoles()) {
            // Form selalu mengirim roles_submitted, jadi mengosongkan pilihan peran ditolak. Tanpa penanda itu (kolom
            // peran memang tidak dikirim) peran tidak diubah.
            $rules['roles'] = [Rule::requiredIf(fn () => $this->boolean('roles_submitted')), 'array', 'min:1', $this->rolesAllowed()];
            $rules['roles.*'] = ['integer', 'distinct', Rule::exists('roles', 'id')->where('guard_name', PermissionCatalog::GUARD)];
        }

        if ($this->canChangeCredentials()) {
            $rules['username'] = ['required', 'string', 'max:255', 'regex:/^\S+$/', Rule::unique('users', 'username')->ignore($record)];
            $rules['password'] = $this->passwordRules();
        }

        if ($this->canChangePhone()) {
            $rules['no_hp'] = ['nullable', 'string', 'max:20', $this->validPhone()];
        }

        if ($this->managesDataAccess()) {
            $rules['data_access_areas'] = ['required', 'array', 'min:1'];
            $rules['data_access_areas.*'] = ['integer', Rule::exists('areas', 'id')];
        }

        if ($this->grantsSuperAdmin()) {
            $rules['confirm_global_access'] = ['accepted'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username tidak boleh mengandung spasi.',
            'approval_id.required' => 'Jabatan ini wajib memiliki approval line (atasan).',
            'roles.required' => 'Pilih minimal satu peran.',
            'data_access_areas.required' => 'Pilih minimal satu badan usaha untuk peran Admin.',
            'confirm_global_access.accepted' => 'Centang konfirmasi untuk menjadikan pengguna ini Super Admin.',
            'confirm_global_access.required' => 'Centang konfirmasi untuk menjadikan pengguna ini Super Admin.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_id' => 'ID karyawan',
            'nama_lengkap' => 'nama lengkap',
            'no_hp' => 'No. HP',
            'area_id' => 'area',
            'divisi_id' => 'divisi',
            'jabatan_id' => 'jabatan',
            'position_id' => 'posisi',
            'approval_id' => 'approval line',
            'roles' => 'peran',
            'roles.*' => 'peran',
            'data_access_areas' => 'badan usaha',
        ];
    }

    public function selectedJabatan(): ?Jabatan
    {
        $jabatanId = $this->input('jabatan_id');

        return is_numeric($jabatanId) ? Jabatan::find((int) $jabatanId) : null;
    }

    /**
     * Memilih peran butuh Assign:Role. Tanpa itu, atau bila kolom peran tidak dikirim, peran tidak diubah: pengguna
     * baru mendapat peran dasar dan pengguna lama mempertahankan perannya.
     */
    public function canAssignRoles(): bool
    {
        return $this->user()->can('assignRoles', User::class);
    }

    /**
     * Peran yang dipilih di form; null bila peran tidak diubah (actor tidak boleh memilih peran, atau kolomnya
     * tidak dikirim).
     *
     * @return Collection<int, Role>|null
     */
    public function selectedRoles(): ?Collection
    {
        if (! $this->canAssignRoles() || ! $this->hasAny(['roles', 'roles_submitted'])) {
            return null;
        }

        $ids = collect((array) $this->input('roles'))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique();

        return $this->selectedRoles ??= Role::query()->where('guard_name', PermissionCatalog::GUARD)->whereIn('id', $ids)->get();
    }

    /**
     * Badan usaha hanya berlaku untuk peran Admin (Super Admin melihat semuanya) dan hanya diatur Super Admin.
     */
    public function managesDataAccess(): bool
    {
        $roles = $this->selectedRoles()?->pluck('name') ?? collect();

        return $this->user()->can('manageDataAccess', User::class) && $roles->contains(Role::ADMIN) && ! $roles->contains(Role::SUPER_ADMIN);
    }

    /**
     * Pengguna yang belum Super Admin dijadikan Super Admin: perlu konfirmasi eksplisit.
     */
    private function grantsSuperAdmin(): bool
    {
        return (bool) $this->selectedRoles()?->contains('name', Role::SUPER_ADMIN) && ! $this->isGlobalAdminRecord();
    }

    public function canChangeCredentials(): bool
    {
        $record = $this->record();

        return $record === null || $this->user()->can('changeCredentials', $record);
    }

    public function canChangePhone(): bool
    {
        return $this->user()->can('changePhone', [User::class, $this->record()]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', 'max:255', Password::defaults()];
    }

    protected function isGlobalAdminRecord(): bool
    {
        return DataAccessService::hasGlobalAccess($this->record());
    }

    private function areaInScope(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $currentAreaId = $this->record()?->getOriginal('area_id');

            if ((string) $value !== (string) $currentAreaId && ! DataAccessService::canAccessArea($this->user(), $value)
                && DataAccessService::isAreaScopedAdmin($this->user())) {
                $fail('Area di luar cakupan badan usaha Anda.');
            }
        };
    }

    private function rolesAllowed(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $violation = RoleAssignment::violation($this->user(), $this->record(), $this->selectedRoles());

            if ($violation !== null) {
                $fail($violation);
            }
        };
    }

    private function validApprover(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $record = $this->record();
            $approvalId = (int) $value;

            if ($record && $approvalId === (int) $record->id) {
                $fail('Approval line tidak boleh dirinya sendiri.');

                return;
            }

            if ($record && ApprovalScopeService::createsApprovalCycle((int) $record->id, $approvalId)) {
                $fail('Approval line membentuk siklus: atasan yang dipilih adalah bawahan karyawan ini.');

                return;
            }

            $selectable = ApprovalLineService::selectableApproverIds($this->user(), $record === null);
            $allowed = $selectable === null
                || in_array($approvalId, $selectable, true)
                || $approvalId === (int) $record?->getOriginal('approval_id')
                || $approvalId === (int) ApprovalLineService::suggest((int) $this->input('divisi_id'), $record?->id)?->id;

            if (! $allowed) {
                $fail('Approval line di luar cakupan Anda.');
            }
        };
    }

    private function validPhone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $number = WhatsAppNumber::toLocal((string) $value);

            if (! $number) {
                $fail('Format No. HP WhatsApp Indonesia tidak valid, contoh 081234567890.');

                return;
            }

            $exists = User::withTrashed()
                ->where('no_hp', $number)
                ->when($this->record(), fn ($query, User $record) => $query->whereKeyNot($record->id))
                ->exists();

            if ($exists) {
                $fail('No. HP sudah digunakan user lain.');
            }
        };
    }
}
