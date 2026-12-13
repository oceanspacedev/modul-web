<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Memisahkan jabatan karyawan dari peran akses sistem.
 *
 * Sebelumnya satu role Spatie dipakai untuk dua hal: jabatan karyawan dari DnD (STAFF, MANAGER, ...) sekaligus pembawa
 * hak akses. Sekarang:
 *
 * - Jabatan pindah ke tabel `jabatans` (users.jabatan_id). Sasaran dokumen dan modul belajar ikut menunjuk ke sana.
 * - Tabel `roles` hanya berisi peran akses sistem seperti di filament-shield: Super Admin, Admin, User, Trainer,
 *   OD Staff, OD Leader, dan peran buatan admin. Satu pengguna boleh memegang beberapa peran.
 * - Hak akses memakai nama `Aksi:Subjek` (ViewAny:Training, Update:Role).
 *
 * Akses yang sudah ada dibawa apa adanya: ADMIN seluruh badan usaha menjadi Super Admin, ADMIN badan usaha tertentu
 * menjadi Admin, jabatan lain menjadi User (atau peran "Akses <jabatan>" bila hak aksesnya berbeda dari STAFF), dan
 * hak akses per orang (Trainer, OD Report, Impersonate) menjadi peran.
 *
 * Semua nama di sini sengaja ditulis ulang (bukan dari model) supaya migrasi tetap sama walau kode berubah.
 */
return new class extends Migration
{
    private const SUPER_ADMIN = 'Super Admin';

    private const ADMIN = 'Admin';

    private const USER = 'User';

    private const TRAINER = 'Trainer';

    private const OD_STAFF = 'OD Staff';

    private const OD_LEADER = 'OD Leader';

    private const IMPERSONATE = 'Impersonate';

    private const JABATAN = [
        'ADMIN' => 100,
        'STAFF' => 10,
        'TEAM LEADER' => 20,
        'COORDINATOR' => 30,
        'MANAGER' => 40,
        'CHIEF' => 50,
        'BOD' => 60,
    ];

    private const TRAINER_PERMISSIONS = ['manage-trainings', 'manage-videos', 'manage-documents', 'manage-learning-modules'];

    private const STAFF_PERMISSIONS = ['view-dashboard', 'view-videos', 'comment-videos', 'view-my-trainings', 'view-documents', 'view-learning-modules'];

    /** Hak akses lama => penggantinya. */
    private const LEGACY = [
        'view-dashboard' => ['View:Dashboard'],
        'view-videos' => ['ViewAny:Video'],
        'manage-videos' => ['ViewAny:Video', 'Create:Video', 'Update:Video', 'Delete:Video'],
        'comment-videos' => ['Create:VideoComment'],
        'manage-trainings' => ['ViewAny:Training', 'View:Training', 'Create:Training', 'Update:Training', 'Delete:Training'],
        'view-my-trainings' => ['View:MyTrainings'],
        'manage-learning-modules' => ['ViewAny:LearningModule', 'View:LearningModule', 'Create:LearningModule', 'Update:LearningModule', 'Delete:LearningModule'],
        'view-learning-modules' => ['View:MyLearningModules'],
        'manage-documents' => ['ViewAny:Document', 'View:Document', 'Create:Document', 'Update:Document', 'Delete:Document', 'Restore:Document'],
        'view-documents' => ['ViewAny:Document', 'View:Document'],
        'access-od-report' => ['Access:OdReport'],
        'manage-od-report' => ['Access:OdReport', 'Manage:OdReport'],
        'manage-users' => ['ViewAny:User', 'Create:User', 'Update:User', 'Delete:User', 'Restore:User'],
        'impersonate-users' => ['Impersonate:User'],
        'manage-roles' => ['ViewAny:Role', 'View:Role', 'Create:Role', 'Update:Role', 'Delete:Role', 'Assign:Role'],
        'manage-master-data' => [
            'ViewAny:Area', 'Create:Area', 'Update:Area', 'Delete:Area',
            'ViewAny:Divisi', 'Create:Divisi', 'Update:Divisi', 'Delete:Divisi',
            'ViewAny:Position', 'Create:Position', 'Update:Position', 'Delete:Position',
            'ViewAny:Jabatan', 'Create:Jabatan', 'Update:Jabatan', 'Delete:Jabatan',
            'ViewAny:DokumenType', 'Create:DokumenType', 'Update:DokumenType', 'Delete:DokumenType',
        ],
    ];

    /** Hak akses baru yang tidak punya padanan lama; di instalasi baru Admin langsung mendapatkannya. */
    private const ADDED = ['Delete:VideoComment'];

    /** @var array<string, int> nama hak akses baru => id */
    private array $permissionIds = [];

    /** @var array<string, int> nama peran baru => id */
    private array $roleIds = [];

    /** @var array<string, true> pasangan "role:user" yang sudah dicatat */
    private array $assigned = [];

    public function up(): void
    {
        $morph = (new User)->getMorphClass();
        $oldRoles = DB::table('roles')->where('guard_name', 'web')->orderBy('id')->get();
        $oldPermissions = DB::table('permissions')->where('guard_name', 'web')->pluck('name', 'id');

        $this->moveJabatan($oldRoles, $morph);

        DB::transaction(function () use ($oldRoles, $oldPermissions, $morph) {
            $this->convertRoles($oldRoles, $oldPermissions, $morph);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['level', 'requires_approval']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('data_access');
        });

        app('cache')->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        throw new RuntimeException('Pemisahan jabatan dan peran sistem tidak dapat dibatalkan. Pulihkan database dari backup sebelum migrasi ini.');
    }

    /**
     * Jabatan menjadi master sendiri dengan id yang sama dengan role lamanya, jadi sasaran dokumen dan modul cukup
     * dipindahkan tanpa dipetakan ulang.
     *
     * @param  Collection<int, object>  $oldRoles
     */
    private function moveJabatan(Collection $oldRoles, string $morph): void
    {
        Schema::create('jabatans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('level')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->timestamps();
        });

        $now = now();
        foreach ($oldRoles as $role) {
            DB::table('jabatans')->insert([
                'id' => $role->id,
                'name' => $role->name,
                'level' => $role->level,
                'requires_approval' => (bool) $role->requires_approval,
                'created_at' => $role->created_at ?? $now,
                'updated_at' => $now,
            ]);
        }

        // Dibandingkan di PHP karena collation MySQL tidak membedakan huruf besar/kecil.
        $existing = $oldRoles->map(fn (object $role) => mb_strtoupper($role->name))->all();
        foreach (self::JABATAN as $name => $level) {
            if (! in_array($name, $existing, true)) {
                DB::table('jabatans')->insert(['name' => $name, 'level' => $level, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('jabatan_id')->nullable()->after('position_id')->index();
        });

        // Level terendah dulu, jadi user dengan lebih dari satu role lama memakai jabatan tertingginya.
        foreach ($oldRoles->sortBy(fn (object $role) => $role->level ?? -1) as $role) {
            $this->usersWithRole($role->id, $morph)->chunk(500)->each(
                fn (Collection $ids) => DB::table('users')->whereIn('id', $ids)->update(['jabatan_id' => $role->id])
            );
        }

        if (Schema::hasIndex('documents', 'documents_name_divisi_id_role_id_path_unique')) {
            Schema::table('documents', fn (Blueprint $table) => $table->dropUnique('documents_name_divisi_id_role_id_path_unique'));
        }
        Schema::table('documents', fn (Blueprint $table) => $table->renameColumn('role_id', 'jabatan_id'));
        Schema::table('documents', fn (Blueprint $table) => $table->unique(['name', 'divisi_id', 'jabatan_id', 'path']));

        Schema::create('learning_module_jabatan', function (Blueprint $table) {
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jabatan_id')->constrained('jabatans')->cascadeOnDelete();
            $table->primary(['learning_module_id', 'jabatan_id']);
        });

        DB::table('learning_module_role')->orderBy('learning_module_id')->get()->chunk(500)->each(
            fn (Collection $rows) => DB::table('learning_module_jabatan')->insert(
                $rows->map(fn (object $row) => ['learning_module_id' => $row->learning_module_id, 'jabatan_id' => $row->role_id])->all()
            )
        );
        Schema::drop('learning_module_role');
    }

    /**
     * @param  Collection<int, object>  $oldRoles
     * @param  Collection<int, string>  $oldPermissions  id => nama
     */
    private function convertRoles(Collection $oldRoles, Collection $oldPermissions, string $morph): void
    {
        $now = now();

        // Nama lama disingkirkan dulu: di MySQL "ADMIN" dan "Admin" dianggap sama oleh indeks unik.
        foreach ($oldRoles as $role) {
            DB::table('roles')->where('id', $role->id)->update(['name' => '__jabatan_'.$role->id]);
        }

        $newNames = collect(self::LEGACY)->flatten()->merge(self::ADDED)->unique()->values();
        foreach ($newNames as $name) {
            $this->permissionIds[$name] = (int) (DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]));
        }

        /** @var Collection<int, list<string>> $rolePermissions role lama => nama hak akses lamanya */
        $rolePermissions = DB::table('role_has_permissions')->get()->groupBy('role_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => $oldPermissions[$row->permission_id] ?? null)->filter()->values()->all());

        // Instalasi yang sudah berjalan: peran User mewarisi hak akses jabatan STAFF apa adanya, dan Admin hanya
        // membawa padanan hak akses lama (hak akses yang benar-benar baru diberikan Super Admin bila perlu).
        $installed = DB::table('users')->exists();
        $staff = $oldRoles->first(fn (object $role) => $role->name === 'STAFF');
        $userPermissions = $installed && $staff
            ? $this->translate($rolePermissions[$staff->id] ?? [])
            : $this->translate(self::STAFF_PERMISSIONS);

        $this->role(self::SUPER_ADMIN, []);
        $this->role(self::ADMIN, $installed ? $this->translate(array_keys(self::LEGACY)) : $newNames->all());
        $this->role(self::USER, $userPermissions);
        $this->role(self::TRAINER, $this->translate(self::TRAINER_PERMISSIONS));
        $this->role(self::OD_STAFF, $this->translate(['access-od-report']));
        $this->role(self::OD_LEADER, $this->translate(['manage-od-report']));

        foreach ($oldRoles as $role) {
            $userIds = $this->usersWithRole($role->id, $morph);

            if ($userIds->isEmpty()) {
                continue;
            }

            if ($role->name === 'ADMIN') {
                $scoped = DB::table('users')->whereIn('id', $userIds)->where('data_access', 'selected')->pluck('id');
                $this->assign(self::ADMIN, $scoped, $morph);
                $this->assign(self::SUPER_ADMIN, $userIds->diff($scoped), $morph);

                continue;
            }

            $permissions = $this->translate($rolePermissions[$role->id] ?? []);
            $sameAsUser = array_diff($permissions, $userPermissions) === [] && array_diff($userPermissions, $permissions) === [];

            $this->assign($sameAsUser ? self::USER : $this->role('Akses '.Str::title($role->name), $permissions), $userIds, $morph);
        }

        // User tanpa role lama tetap mendapat peran dasar.
        $this->assign(self::USER, DB::table('users')->whereNotIn('id', DB::table('model_has_roles')->where('model_type', $morph)->select('model_id'))->pluck('id'), $morph);

        $this->convertDirectPermissions($oldPermissions, $morph);

        $oldRoleIds = $oldRoles->pluck('id');
        $oldPermissionIds = $oldPermissions->keys()->diff(array_values($this->permissionIds));

        DB::table('model_has_roles')->whereIn('role_id', $oldRoleIds)->delete();
        DB::table('role_has_permissions')->whereIn('role_id', $oldRoleIds)->delete();
        DB::table('role_has_permissions')->whereIn('permission_id', $oldPermissionIds)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $oldPermissionIds)->delete();
        DB::table('roles')->whereIn('id', $oldRoleIds)->delete();
        DB::table('permissions')->whereIn('id', $oldPermissionIds)->delete();
    }

    /**
     * Hak akses yang dulu diberikan per orang dari form user menjadi peran; sisanya (bila ada) tetap hak akses
     * langsung dengan nama barunya.
     *
     * @param  Collection<int, string>  $oldPermissions
     */
    private function convertDirectPermissions(Collection $oldPermissions, string $morph): void
    {
        $bundled = [...self::TRAINER_PERMISSIONS, 'manage-od-report', 'access-od-report', 'impersonate-users'];
        $direct = DB::table('model_has_permissions')->where('model_type', $morph)->get()->groupBy('model_id');

        foreach ($direct as $userId => $rows) {
            $names = $rows->map(fn (object $row) => $oldPermissions[$row->permission_id] ?? null)->filter()->values();
            $user = collect([(int) $userId]);

            if ($names->intersect(self::TRAINER_PERMISSIONS)->isNotEmpty()) {
                $this->assign(self::TRAINER, $user, $morph);
            }

            if ($names->contains('manage-od-report')) {
                $this->assign(self::OD_LEADER, $user, $morph);
            } elseif ($names->contains('access-od-report')) {
                $this->assign(self::OD_STAFF, $user, $morph);
            }

            if ($names->contains('impersonate-users')) {
                $this->assign($this->role(self::IMPERSONATE, ['Impersonate:User']), $user, $morph);
            }

            foreach ($this->translate($names->diff($bundled)->all()) as $name) {
                DB::table('model_has_permissions')->insertOrIgnore([
                    'permission_id' => $this->permissionIds[$name], 'model_type' => $morph, 'model_id' => (int) $userId,
                ]);
            }
        }
    }

    /**
     * Buat peran (sekali) dengan hak aksesnya, lalu kembalikan namanya.
     *
     * @param  list<string>  $permissions
     */
    private function role(string $name, array $permissions): string
    {
        if (isset($this->roleIds[$name])) {
            return $name;
        }

        $now = now();
        $this->roleIds[$name] = (int) DB::table('roles')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

        foreach (array_unique($permissions) as $permission) {
            DB::table('role_has_permissions')->insert(['permission_id' => $this->permissionIds[$permission], 'role_id' => $this->roleIds[$name]]);
        }

        return $name;
    }

    /**
     * @param  Collection<int, int>  $userIds
     */
    private function assign(string $role, Collection $userIds, string $morph): void
    {
        $rows = [];
        foreach ($userIds as $userId) {
            $key = $role.':'.$userId;
            if (! isset($this->assigned[$key])) {
                $this->assigned[$key] = true;
                $rows[] = ['role_id' => $this->roleIds[$role], 'model_type' => $morph, 'model_id' => (int) $userId];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('model_has_roles')->insert($chunk);
        }
    }

    /**
     * @param  array<int, string>  $legacy  nama hak akses lama
     * @return list<string> nama hak akses baru
     */
    private function translate(array $legacy): array
    {
        return collect($legacy)->flatMap(fn (string $name) => self::LEGACY[$name] ?? [])->unique()->values()->all();
    }

    /** @return Collection<int, int> */
    private function usersWithRole(int $roleId, string $morph): Collection
    {
        return DB::table('model_has_roles')->where('role_id', $roleId)->where('model_type', $morph)->orderBy('model_id')
            ->pluck('model_id')->map(fn ($id) => (int) $id);
    }
};
