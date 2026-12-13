<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Support\Access\PermissionCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    /**
     * Authorization is handled by RolePolicy on the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Str::squish((string) $this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName()],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::names())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama peran wajib diisi.',
            'permissions.*.in' => 'Hak akses yang dipilih tidak dikenal.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama peran', 'permissions' => 'hak akses'];
    }

    /**
     * Hak akses yang dicentang, tanpa yang dobel.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return array_values(array_unique((array) $this->validated('permissions', [])));
    }

    /**
     * Nama peran unik tanpa membedakan huruf besar/kecil (di MySQL indeksnya memang begitu, di SQLite tidak).
     */
    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = Role::query()
                ->where('guard_name', PermissionCatalog::GUARD)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                ->when($this->route('role'), fn ($query, Role $role) => $query->whereKeyNot($role->getKey()))
                ->exists();

            if ($taken) {
                $fail('Nama peran tersebut sudah ada.');
            }
        };
    }
}
