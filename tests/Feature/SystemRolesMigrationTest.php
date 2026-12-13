<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Migrasi yang memisahkan jabatan dari peran sistem, dijalankan di atas database berisi data lama (satu role Spatie
 * per user sebagai jabatan, hak akses lama, Trainer / OD / Impersonate per orang). Database lamanya file SQLite
 * tersendiri, jadi database tes tidak tersentuh.
 */
class SystemRolesMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_13_110000_separate_jabatan_from_system_roles';

    private const OLD_PERMISSIONS = [
        'view-dashboard', 'view-videos', 'manage-videos', 'comment-videos', 'manage-trainings', 'view-my-trainings',
        'manage-learning-modules', 'view-learning-modules', 'manage-documents', 'view-documents', 'access-od-report',
        'manage-od-report', 'manage-users', 'impersonate-users', 'manage-roles', 'manage-master-data',
    ];

    private const STAFF = ['view-dashboard', 'view-videos', 'comment-videos', 'view-my-trainings', 'view-documents', 'view-learning-modules'];

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/modul-legacy-'.Str::uuid().'.sqlite';
        touch($this->path);
        config(['database.connections.legacy' => [...config('database.connections.sqlite'), 'database' => $this->path]]);

        // Semua migrasi kecuali yang diuji: ia dicatat sudah jalan dulu, lalu catatannya dihapus sebelum dijalankan.
        Artisan::call('migrate:install', ['--database' => 'legacy']);
        $this->legacy()->table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => 1]);
        Artisan::call('migrate', ['--database' => 'legacy', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('legacy');
        @unlink($this->path);

        parent::tearDown();
    }

    private function legacy(): ConnectionInterface
    {
        return DB::connection('legacy');
    }

    private function migrate(): void
    {
        $this->legacy()->table('migrations')->where('migration', self::MIGRATION)->delete();
        Artisan::call('migrate', ['--database' => 'legacy', '--force' => true]);
    }

    /** @return array<string, int> nama => id */
    private function ids(string $table): array
    {
        return $this->legacy()->table($table)->pluck('id', 'name')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<string>  $roles  role lama (jabatan)
     * @param  list<string>  $direct  hak akses lama yang diberikan langsung
     */
    private function legacyUser(string $username, array $roles, array $direct = [], array $attributes = []): int
    {
        $id = (int) $this->legacy()->table('users')->insertGetId([
            'nama_lengkap' => Str::upper($username), 'username' => $username, 'password' => 'x', 'divisi_id' => 1, 'area_id' => 1,
            'data_access' => 'all', ...$attributes,
        ]);

        $roleIds = $this->ids('roles');
        $permissionIds = $this->ids('permissions');
        foreach ($roles as $role) {
            $this->legacy()->table('model_has_roles')->insert(['role_id' => $roleIds[$role], 'model_type' => User::class, 'model_id' => $id]);
        }
        foreach ($direct as $permission) {
            $this->legacy()->table('model_has_permissions')->insert(['permission_id' => $permissionIds[$permission], 'model_type' => User::class, 'model_id' => $id]);
        }

        return $id;
    }

    /** @return list<string> */
    private function rolesOf(int $userId): array
    {
        return $this->legacy()->table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_id', $userId)->orderBy('roles.name')->pluck('roles.name')->all();
    }

    /** @return list<string> */
    private function permissionsOfRole(string $role): array
    {
        return $this->legacy()->table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('roles.name', $role)->orderBy('permissions.name')->pluck('permissions.name')->all();
    }

    private function seedLegacyData(): void
    {
        $db = $this->legacy();

        $db->table('areas')->insert([['id' => 1, 'name' => 'PT SATU'], ['id' => 2, 'name' => 'PT DUA']]);
        $db->table('divisis')->insert(['id' => 1, 'name' => 'UMUM', 'area_id' => 1]);

        foreach (self::OLD_PERMISSIONS as $name) {
            if (! $db->table('permissions')->where('name', $name)->exists()) {
                $db->table('permissions')->insert(['name' => $name, 'guard_name' => 'web']);
            }
        }
        $db->table('roles')->insert(['name' => 'SUPERVISOR GUDANG', 'guard_name' => 'web', 'level' => 25, 'requires_approval' => true]);

        // Seperti produksi: ADMIN punya semuanya, jabatan lain hak akses STAFF. MANAGER diberi tambahan kelola user.
        $roleIds = $this->ids('roles');
        $permissionIds = $this->ids('permissions');
        $db->table('role_has_permissions')->delete();
        $grant = fn (string $role, array $permissions) => $db->table('role_has_permissions')->insert(
            array_map(fn (string $permission) => ['role_id' => $roleIds[$role], 'permission_id' => $permissionIds[$permission]], $permissions)
        );
        $grant('ADMIN', self::OLD_PERMISSIONS);
        foreach (['STAFF', 'TEAM LEADER', 'COORDINATOR', 'CHIEF', 'BOD', 'SUPERVISOR GUDANG'] as $role) {
            $grant($role, self::STAFF);
        }
        $grant('MANAGER', [...self::STAFF, 'manage-users']);
    }

    public function test_existing_access_is_carried_over_to_system_roles(): void
    {
        $this->seedLegacyData();
        $db = $this->legacy();
        $jabatanIds = $this->ids('roles');

        $super = $this->legacyUser('super', ['ADMIN']);
        $scoped = $this->legacyUser('scoped', ['ADMIN'], [], ['data_access' => 'selected']);
        $db->table('user_area_access')->insert(['user_id' => $scoped, 'area_id' => 2]);
        $staff = $this->legacyUser('staff', ['STAFF']);
        $trainer = $this->legacyUser('trainer', ['TEAM LEADER'], ['manage-trainings', 'manage-videos', 'manage-documents', 'manage-learning-modules']);
        $odLeader = $this->legacyUser('od.leader', ['STAFF'], ['access-od-report', 'manage-od-report']);
        $odStaff = $this->legacyUser('od.staff', ['STAFF'], ['access-od-report', 'impersonate-users']);
        $manager = $this->legacyUser('manager', ['MANAGER']);
        $noRole = $this->legacyUser('tanpa.role', []);
        $archived = $this->legacyUser('arsip', ['SUPERVISOR GUDANG'], [], ['deleted_at' => now()]);
        $stray = $this->legacyUser('sisa', ['STAFF'], ['manage-roles']);

        $db->table('documents')->insert([
            ['name' => 'Untuk Staff', 'divisi_id' => 1, 'role_id' => $jabatanIds['STAFF'], 'document_type' => 1, 'path' => 'a.pdf'],
            ['name' => 'Untuk Semua', 'divisi_id' => 1, 'role_id' => null, 'document_type' => 1, 'path' => 'b.pdf'],
        ]);
        $moduleId = $db->table('learning_modules')->insertGetId(['title' => 'Modul Manager']);
        $db->table('learning_module_role')->insert(['learning_module_id' => $moduleId, 'role_id' => $jabatanIds['MANAGER']]);

        $this->migrate();

        // Jabatan: id sama dengan role lamanya, level dan kewajiban approval ikut terbawa.
        $jabatans = $db->table('jabatans')->get()->keyBy('name');
        $this->assertEqualsCanonicalizing(array_keys($jabatanIds), $jabatans->keys()->all());
        foreach ($jabatanIds as $name => $id) {
            $this->assertSame($id, (int) $jabatans[$name]->id);
        }
        $this->assertSame(25, (int) $jabatans['SUPERVISOR GUDANG']->level);
        $this->assertTrue((bool) $jabatans['SUPERVISOR GUDANG']->requires_approval);
        $this->assertSame(100, (int) $jabatans['ADMIN']->level);

        $jabatanOf = fn (int $userId) => $db->table('users')->where('id', $userId)->value('jabatan_id');
        $this->assertSame($jabatanIds['ADMIN'], (int) $jabatanOf($super));
        $this->assertSame($jabatanIds['TEAM LEADER'], (int) $jabatanOf($trainer));
        $this->assertSame($jabatanIds['SUPERVISOR GUDANG'], (int) $jabatanOf($archived));
        $this->assertNull($jabatanOf($noRole));

        // Peran: hanya peran sistem, tidak ada lagi nama jabatan maupun hak akses lama.
        $this->assertEqualsCanonicalizing(
            ['Super Admin', 'Admin', 'User', 'Trainer', 'OD Staff', 'OD Leader', 'Impersonate', 'Akses Manager'],
            $db->table('roles')->pluck('name')->all()
        );
        $this->assertSame(0, $db->table('permissions')->whereIn('name', self::OLD_PERMISSIONS)->count());

        $this->assertSame(['Super Admin'], $this->rolesOf($super));
        $this->assertSame(['Admin'], $this->rolesOf($scoped));
        $this->assertSame([2], $db->table('user_area_access')->where('user_id', $scoped)->pluck('area_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['User'], $this->rolesOf($staff));
        $this->assertSame(['Trainer', 'User'], $this->rolesOf($trainer));
        $this->assertSame(['OD Leader', 'User'], $this->rolesOf($odLeader));
        $this->assertSame(['Impersonate', 'OD Staff', 'User'], $this->rolesOf($odStaff));
        $this->assertSame(['Akses Manager'], $this->rolesOf($manager));
        $this->assertSame(['User'], $this->rolesOf($noRole));
        $this->assertSame(['User'], $this->rolesOf($archived));
        $this->assertSame(['User'], $this->rolesOf($stray));

        // Isi peran: User mewarisi STAFF, jabatan yang berbeda hak aksesnya menjadi peran sendiri.
        $userPermissions = ['Create:VideoComment', 'View:Dashboard', 'View:Document', 'View:MyLearningModules', 'View:MyTrainings', 'ViewAny:Document', 'ViewAny:Video'];
        $this->assertSame($userPermissions, $this->permissionsOfRole('User'));
        $this->assertEqualsCanonicalizing(
            [...$userPermissions, 'ViewAny:User', 'Create:User', 'Update:User', 'Delete:User', 'Restore:User'],
            $this->permissionsOfRole('Akses Manager')
        );
        $this->assertSame(['Impersonate:User'], $this->permissionsOfRole('Impersonate'));
        $this->assertSame(['Access:OdReport'], $this->permissionsOfRole('OD Staff'));
        $this->assertSame(['Access:OdReport', 'Manage:OdReport'], $this->permissionsOfRole('OD Leader'));
        $this->assertSame([], $this->permissionsOfRole('Super Admin'));
        $this->assertContains('Update:Training', $this->permissionsOfRole('Trainer'));
        $this->assertNotContains('ViewAny:User', $this->permissionsOfRole('Trainer'));
        // Admin membawa padanan semua hak akses lama; hak akses yang benar-benar baru tidak ikut diberikan diam-diam.
        $this->assertSame($db->table('permissions')->count() - 1, count($this->permissionsOfRole('Admin')));
        $this->assertNotContains('Delete:VideoComment', $this->permissionsOfRole('Admin'));
        $this->assertContains('Assign:Role', $this->permissionsOfRole('Admin'));

        // Hak akses per orang yang sudah menjadi peran tidak tersisa sebagai hak langsung; yang lain diterjemahkan.
        $direct = fn (int $userId) => $db->table('model_has_permissions')->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_id', $userId)->orderBy('permissions.name')->pluck('permissions.name')->all();
        $this->assertSame([], $direct($trainer));
        $this->assertSame([], $direct($odStaff));
        $this->assertSame(['Assign:Role', 'Create:Role', 'Delete:Role', 'Update:Role', 'View:Role', 'ViewAny:Role'], $direct($stray));

        // Sasaran dokumen dan modul menunjuk ke jabatan yang sama.
        $this->assertSame($jabatanIds['STAFF'], (int) $db->table('documents')->where('name', 'Untuk Staff')->value('jabatan_id'));
        $this->assertNull($db->table('documents')->where('name', 'Untuk Semua')->value('jabatan_id'));
        $this->assertSame($jabatanIds['MANAGER'], (int) $db->table('learning_module_jabatan')->where('learning_module_id', $moduleId)->value('jabatan_id'));

        $schema = Schema::connection('legacy');
        $this->assertFalse($schema->hasTable('learning_module_role'));
        $this->assertFalse($schema->hasColumn('documents', 'role_id'));
        $this->assertFalse($schema->hasColumn('roles', 'level'));
        $this->assertFalse($schema->hasColumn('roles', 'requires_approval'));
        $this->assertFalse($schema->hasColumn('users', 'data_access'));
    }

    public function test_user_role_keeps_the_customised_staff_permissions(): void
    {
        $this->seedLegacyData();
        $db = $this->legacy();

        // Admin pernah mencabut dashboard dari STAFF dan memberinya kelola dokumen.
        $roleIds = $this->ids('roles');
        $permissionIds = $this->ids('permissions');
        $db->table('role_has_permissions')->where('role_id', $roleIds['STAFF'])->where('permission_id', $permissionIds['view-dashboard'])->delete();
        $db->table('role_has_permissions')->insert(['role_id' => $roleIds['STAFF'], 'permission_id' => $permissionIds['manage-documents']]);
        $staff = $this->legacyUser('staff', ['STAFF']);
        $leader = $this->legacyUser('leader', ['TEAM LEADER']);

        $this->migrate();

        $user = $this->permissionsOfRole('User');
        $this->assertNotContains('View:Dashboard', $user);
        $this->assertContains('Update:Document', $user);
        $this->assertSame(['User'], $this->rolesOf($staff));

        // TEAM LEADER masih memakai hak akses bawaan, yang sekarang berbeda dari STAFF: jadi peran sendiri.
        $this->assertSame(['Akses Team Leader'], $this->rolesOf($leader));
        $this->assertContains('View:Dashboard', $this->permissionsOfRole('Akses Team Leader'));
        $this->assertNotContains('Update:Document', $this->permissionsOfRole('Akses Team Leader'));
    }
}
