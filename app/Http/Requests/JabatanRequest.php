<?php

namespace App\Http\Requests;

use App\Models\Jabatan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class JabatanRequest extends FormRequest
{
    /**
     * Authorization is handled by the #[Authorize] attributes on JabatanController.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::upper(Str::squish((string) $this->input('name'))),
            'level' => filled($this->input('level')) ? $this->input('level') : null,
            'requires_approval' => $this->boolean('requires_approval'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->uniqueName()],
            'level' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'requires_approval' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama jabatan', 'level' => 'level', 'requires_approval' => 'approval line'];
    }

    /**
     * Nama jabatan unik tanpa membedakan huruf besar/kecil, sama seperti pencocokan nama saat sinkronisasi DnD.
     */
    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = Jabatan::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                ->when($this->route('jabatan'), fn ($query, Jabatan $jabatan) => $query->whereKeyNot($jabatan->getKey()))
                ->exists();

            if ($taken) {
                $fail('Nama jabatan tersebut sudah ada.');
            }
        };
    }
}
