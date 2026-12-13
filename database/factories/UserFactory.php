<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => $this->faker->unique()->userName(),
            'nama_lengkap' => strtoupper($this->faker->name()),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'divisi_id' => 1,
        ];
    }

    /**
     * Pasang jabatan karyawan setelah user dibuat. Jabatan tidak membawa hak akses; perannya tetap peran dasar (User).
     */
    public function jabatan(string $name): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignJabatan($name));
    }

    /**
     * Ganti peran akses user (peran dasar dari User::created ikut diganti).
     */
    public function roles(string ...$names): static
    {
        return $this->afterCreating(function (User $user) use ($names): void {
            $user->syncRoles(array_map(fn (string $name) => Role::findOrCreate($name, 'web'), $names));
        });
    }

    /**
     * Super Admin: semua hak akses dan seluruh badan usaha.
     */
    public function admin(): static
    {
        return $this->jabatan('ADMIN')->roles(Role::SUPER_ADMIN);
    }

    /**
     * Admin badan usaha: peran Admin dengan akses data ke badan usaha yang diberikan (bawaan: areanya sendiri).
     */
    public function areaAdmin(int ...$areaIds): static
    {
        return $this->jabatan('ADMIN')->roles(Role::ADMIN)->afterCreating(function (User $user) use ($areaIds): void {
            $areaIds === [] ? $user->grantOwnAreaAccess() : $user->dataAccessAreas()->sync($areaIds);
        });
    }

    public function staff(): static
    {
        return $this->jabatan('STAFF');
    }

    /**
     * Tambahan peran Trainer di samping peran dasarnya.
     */
    public function trainer(): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(Role::findOrCreate(Role::TRAINER, 'web')));
    }

    /**
     * Indicate that the model's email address should be unverified.
     *
     * @return static
     */
    public function unverified()
    {
        return $this->state(function (array $attributes) {
            return [
                'email_verified_at' => null,
            ];
        });
    }
}
