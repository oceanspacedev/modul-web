<?php

namespace App\Http\Requests;

use App\Models\Application;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ApplicationRequest extends FormRequest
{
    /**
     * Authorization is handled by the #[Authorize] attributes on ApplicationController.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = trim((string) $this->input('name'));
        $url = trim((string) $this->input('url'));

        $this->merge([
            'name' => $name,
            'code' => Str::slug((string) ($this->input('code') ?: $name)),
            'url' => $url === '' || str_contains($url, '://') ? $url : 'https://'.$url,
        ]);
        $this->mergeIfMissing(['is_active' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $application = $this->route('application');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('applications', 'name')->ignore($application)],
            // Kode sudah dipakai link dan aplikasi yang tersambung, jadi hanya diisi saat menambah.
            'code' => $application instanceof Application
                ? ['exclude']
                : ['required', 'string', 'max:40', Rule::unique('applications', 'code')],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama aplikasi',
            'code' => 'kode',
            'url' => 'domain',
            'is_active' => 'status',
        ];
    }
}
