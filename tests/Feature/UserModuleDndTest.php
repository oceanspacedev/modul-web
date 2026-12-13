<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * User module aligned with DnD: area/divisi/jabatan/posisi/approval line, data access scope and DnD sync.
 */
class UserModuleDndTest extends TestCase
{
    private function superAdmin(): User
    {
        return User::where('username', 'admin')->first();
    }

    private function jabatanId(string $name): int
    {
        return Jabatan::named($name)->id;
    }

    private function roleId(string $name): int
    {
        return Role::findByName($name, 'web')->id;
    }

    /**
     * Full update payload for an existing user, with overrides.
     *
     * @return array<string, mixed>
     */
    private function payloadFor(User $user, array $overrides = []): array
    {
        return [
            'employee_id' => $user->employee_id,
            'nama_lengkap' => $user->nama_lengkap,
            'username' => $user->username,
            'email' => $user->email,
            'area_id' => $user->area_id,
            'divisi_id' => $user->divisi_id,
            'jabatan_id' => $user->jabatan?->id ?? $this->jabatanId('STAFF'),
            'position_id' => $user->position_id,
            'approval_id' => $user->approval_id,
            ...$overrides,
        ];
    }

    private function areaScopedAdmin(Area $area, array $attributes = []): User
    {
        return User::factory()->areaAdmin($area->id)->create(['area_id' => $area->id, ...$attributes])->fresh();
    }

    public function test_super_admin_can_create_user_with_area_divisi_jabatan_position_and_approval(): void
    {
        $area = Area::create(['name' => 'PT MAJU JAYA']);
        $divisi = Divisi::create(['name' => 'SALES', 'area_id' => $area->id]);
        $position = Position::create(['name' => 'SALES EXECUTIVE']);
        $manager = User::factory()->jabatan('MANAGER')->create(['area_id' => $area->id, 'divisi_id' => $divisi->id]);

        $this->actingAs($this->superAdmin())->post('/user', [
            'employee_id' => ' EMP-777 ',
            'nama_lengkap' => '  siti   aminah ',
            'email' => 'Siti@Example.com',
            'no_hp' => '+62 812-9999-0077',
            'area_id' => $area->id,
            'divisi_id' => $divisi->id,
            'jabatan_id' => $this->jabatanId('STAFF'),
            'position_id' => $position->id,
            'approval_id' => $manager->id,
            'username' => 'Siti.Aminah',
            'password' => 'rahasia-kuat-123',
            'roles' => [$this->roleId(Role::USER), $this->roleId(Role::TRAINER)],
        ])->assertRedirect('/user')->assertSessionHas('success');

        $user = User::where('username', 'siti.aminah')->firstOrFail();
        $this->assertSame('EMP-777', $user->employee_id);
        $this->assertSame('SITI AMINAH', $user->nama_lengkap);
        $this->assertSame('siti@example.com', $user->email);
        $this->assertSame('081299990077', $user->no_hp);
        $this->assertSame($area->id, (int) $user->area_id);
        $this->assertSame($divisi->id, (int) $user->divisi_id);
        $this->assertSame($position->id, (int) $user->position_id);
        $this->assertSame($manager->id, (int) $user->approval_id);
        $this->assertSame('STAFF', $user->jabatan->name);
        $this->assertEqualsCanonicalizing([Role::USER, Role::TRAINER], $user->roles->pluck('name')->all());
        $this->assertTrue($user->can('Create:Training'));
        $this->assertFalse($user->isAdministrator());
    }

    public function test_new_user_gets_the_basic_role_and_an_emptied_role_field_is_refused(): void
    {
        $payload = [
            'nama_lengkap' => 'Tanpa Pilihan Peran', 'area_id' => 1, 'divisi_id' => 1, 'jabatan_id' => $this->jabatanId('STAFF'),
            'username' => 'tanpa_peran', 'password' => 'rahasia-kuat-123',
        ];

        // Form yang dikirim dengan pilihan peran dikosongkan ditolak.
        $this->actingAs($this->superAdmin())->from('/user/create')->post('/user', [...$payload, 'roles_submitted' => '1'])
            ->assertRedirect('/user/create')->assertSessionHasErrors('roles');
        $this->assertDatabaseMissing('users', ['username' => 'tanpa_peran']);

        // Tanpa kolom peran sama sekali, pengguna baru mendapat peran dasar.
        $this->actingAs($this->superAdmin())->post('/user', $payload)->assertRedirect('/user')->assertSessionHas('success');
        $this->assertSame([Role::USER], User::where('username', 'tanpa_peran')->firstOrFail()->roles->pluck('name')->all());
    }

    public function test_super_admin_can_create_area_scoped_admin(): void
    {
        $areaB = Area::create(['name' => 'PT CABANG']);

        $this->actingAs($this->superAdmin())->post('/user', [
            'nama_lengkap' => 'Admin Cabang',
            'area_id' => 1,
            'divisi_id' => 1,
            'jabatan_id' => $this->jabatanId('STAFF'),
            'username' => 'admin_cabang',
            'password' => 'rahasia-kuat-123',
            'roles' => [$this->roleId(Role::ADMIN)],
            'data_access_areas' => [$areaB->id],
        ])->assertRedirect('/user')->assertSessionHas('success');

        $user = User::where('username', 'admin_cabang')->firstOrFail();
        $this->assertTrue($user->isAdmin());
        $this->assertSame([Role::ADMIN], $user->roles->pluck('name')->all());
        $this->assertSame([$areaB->id], $user->dataAccessAreas()->pluck('areas.id')->map(fn ($id) => (int) $id)->all());
        $this->assertFalse($user->isAdministrator());
    }

    public function test_jabatan_requiring_approval_needs_an_approval_line(): void
    {
        $role = Jabatan::create(['name' => 'SALES LEAD', 'level' => 15, 'requires_approval' => true]);

        $this->actingAs($this->superAdmin())->from('/user/create')->post('/user', [
            'nama_lengkap' => 'Butuh Atasan',
            'area_id' => 1,
            'divisi_id' => 1,
            'jabatan_id' => $role->id,
            'username' => 'butuh_atasan',
            'password' => 'rahasia-kuat-123',
        ])->assertRedirect('/user/create')->assertSessionHasErrors('approval_id');

        $this->assertDatabaseMissing('users', ['username' => 'butuh_atasan']);
    }

    public function test_only_super_admin_can_grant_the_admin_roles(): void
    {
        // Atasan dengan kelola user dan hak menetapkan peran, serta Admin badan usaha (yang memang punya Assign:Role).
        $manager = User::factory()->staff()->create(['area_id' => 1]);
        $manager->givePermissionTo(['ViewAny:User', 'Create:User', 'Update:User', 'Assign:Role']);
        $areaAdmin = $this->areaScopedAdmin(Area::findOrFail(1));

        foreach ([Role::ADMIN, Role::SUPER_ADMIN] as $role) {
            foreach ([$manager, $areaAdmin] as $actor) {
                $this->actingAs($actor)->from('/user/create')->post('/user', [
                    'nama_lengkap' => 'Calon Admin',
                    'area_id' => 1,
                    'divisi_id' => 1,
                    'jabatan_id' => $this->jabatanId('STAFF'),
                    'approval_id' => $actor->id,
                    'username' => 'calon_admin',
                    'password' => 'rahasia-kuat-123',
                    'roles' => [$this->roleId($role)],
                    'confirm_global_access' => '1',
                    'data_access_areas' => [1],
                ])->assertRedirect('/user/create')->assertSessionHasErrors('roles');
            }
        }

        $this->assertDatabaseMissing('users', ['username' => 'calon_admin']);

        // Promoting an existing employee to Admin is refused too.
        $employee = User::factory()->staff()->create(['area_id' => 1, 'approval_id' => $manager->id]);
        $this->actingAs($manager)->from('/user')->put("/user/{$employee->id}", $this->payloadFor($employee, ['roles' => [$this->roleId(Role::ADMIN)]]))
            ->assertSessionHasErrors('roles');
        $this->assertFalse($employee->fresh()->isAdmin());

        // Peran admin juga tidak ditawarkan di form mereka.
        $this->actingAs($manager)->get('/user/create')->assertOk()
            ->assertSee('name="roles[]"', false)
            ->assertDontSee('data-role="'.Role::ADMIN.'"', false)
            ->assertDontSee('data-role="'.Role::SUPER_ADMIN.'"', false);
    }

    public function test_user_manager_without_assign_role_cannot_change_roles(): void
    {
        $manager = User::factory()->staff()->create(['area_id' => 1]);
        $manager->givePermissionTo(['ViewAny:User', 'Create:User', 'Update:User']);
        $employee = User::factory()->staff()->trainer()->create(['area_id' => 1, 'approval_id' => $manager->id]);

        $this->actingAs($manager)->get("/user/{$employee->id}/edit")->assertOk()->assertDontSee('name="roles[]"', false);

        // Kolom peran yang dikirim paksa diabaikan: peran lama tetap, tidak ada yang bertambah.
        $this->actingAs($manager)->put("/user/{$employee->id}", $this->payloadFor($employee, ['roles' => [$this->roleId(Role::OD_LEADER)]]))
            ->assertRedirect('/user')->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([Role::USER, Role::TRAINER], $employee->fresh()->roles->pluck('name')->all());
    }

    public function test_approval_line_cannot_be_self_or_create_a_cycle(): void
    {
        $boss = User::factory()->jabatan('MANAGER')->create(['area_id' => 1]);
        $lead = User::factory()->jabatan('TEAM LEADER')->create(['area_id' => 1, 'approval_id' => $boss->id]);
        $staff = User::factory()->staff()->create(['area_id' => 1, 'approval_id' => $lead->id]);

        $this->actingAs($this->superAdmin())->from('/user')
            ->put("/user/{$boss->id}", $this->payloadFor($boss, ['approval_id' => $boss->id]))
            ->assertSessionHasErrors('approval_id');

        // boss -> staff would close the loop boss <- lead <- staff.
        $this->actingAs($this->superAdmin())->from('/user')
            ->put("/user/{$boss->id}", $this->payloadFor($boss, ['approval_id' => $staff->id]))
            ->assertSessionHasErrors('approval_id');

        $this->assertNull($boss->fresh()->approval_id);
    }

    public function test_area_scoped_admin_only_sees_and_edits_users_in_their_areas(): void
    {
        $areaA = Area::findOrFail(1);
        $areaB = Area::create(['name' => 'PT AREA LAIN']);
        $scopedAdmin = $this->areaScopedAdmin($areaA);

        $inArea = User::factory()->staff()->create(['nama_lengkap' => 'KARYAWAN AREA SATU', 'username' => 'user_area_satu', 'area_id' => $areaA->id]);
        $outside = User::factory()->staff()->create(['nama_lengkap' => 'KARYAWAN AREA LAIN', 'username' => 'user_area_lain', 'area_id' => $areaB->id]);
        $otherAdmin = User::factory()->areaAdmin()->create([
            'nama_lengkap' => 'ADMIN LAIN SATU AREA', 'username' => 'admin_lain_satu_area', 'area_id' => $areaA->id,
        ]);

        // Usernames are only rendered in the user table rows.
        $this->actingAs($scopedAdmin)->get('/user')
            ->assertOk()
            ->assertSee('user_area_satu')
            ->assertDontSee('user_area_lain')
            ->assertDontSee('KARYAWAN AREA LAIN')
            ->assertDontSee('admin_lain_satu_area');

        $this->actingAs($scopedAdmin)
            ->putJson("/user/{$outside->id}", $this->payloadFor($outside, ['nama_lengkap' => 'DIUBAH']))
            ->assertForbidden();
        $this->assertSame('KARYAWAN AREA LAIN', $outside->fresh()->nama_lengkap);

        // Other ADMIN accounts are managed only by a super admin, even in the same area.
        $this->actingAs($scopedAdmin)
            ->putJson("/user/{$otherAdmin->id}", $this->payloadFor($otherAdmin, ['nama_lengkap' => 'DIUBAH']))
            ->assertForbidden();
        $this->actingAs($scopedAdmin)->deleteJson("/user/{$outside->id}")->assertForbidden();
        $this->assertNotSoftDeleted($outside);

        $this->actingAs($scopedAdmin)
            ->put("/user/{$inArea->id}", $this->payloadFor($inArea, ['nama_lengkap' => 'karyawan area satu baru']))
            ->assertRedirect('/user')
            ->assertSessionHas('success');
        $this->assertSame('KARYAWAN AREA SATU BARU', $inArea->fresh()->nama_lengkap);

        // A scoped admin cannot move an employee into an area outside their scope.
        $this->actingAs($scopedAdmin)->from('/user')
            ->put("/user/{$inArea->id}", $this->payloadFor($inArea->fresh(), ['area_id' => $areaB->id]))
            ->assertSessionHasErrors('area_id');
        $this->assertSame($areaA->id, (int) $inArea->fresh()->area_id);
    }

    public function test_non_admin_supervisor_only_sees_and_edits_their_team(): void
    {
        $supervisor = User::factory()->staff()->create(['nama_lengkap' => 'ATASAN TIM', 'area_id' => 1]);
        $supervisor->givePermissionTo(['ViewAny:User', 'Create:User', 'Update:User', 'Delete:User', 'Restore:User']);

        $direct = User::factory()->staff()->create(['nama_lengkap' => 'BAWAHAN LANGSUNG', 'area_id' => 1, 'approval_id' => $supervisor->id]);
        $secondLevel = User::factory()->staff()->create(['nama_lengkap' => 'BAWAHAN TINGKAT DUA', 'area_id' => 1, 'approval_id' => $direct->id]);
        $outsider = User::factory()->staff()->create(['nama_lengkap' => 'KARYAWAN LUAR TIM', 'area_id' => 1]);

        $this->actingAs($supervisor)->get('/user')
            ->assertOk()
            ->assertSee('BAWAHAN LANGSUNG')
            ->assertSee('BAWAHAN TINGKAT DUA')
            ->assertDontSee('KARYAWAN LUAR TIM');

        $this->actingAs($supervisor)
            ->putJson("/user/{$outsider->id}", $this->payloadFor($outsider, ['nama_lengkap' => 'DIUBAH']))
            ->assertForbidden();
        $this->assertSame('KARYAWAN LUAR TIM', $outsider->fresh()->nama_lengkap);

        $this->actingAs($supervisor)
            ->put("/user/{$direct->id}", $this->payloadFor($direct, ['nama_lengkap' => 'Bawahan Langsung Baru']))
            ->assertRedirect('/user');
        $this->assertSame('BAWAHAN LANGSUNG BARU', $direct->fresh()->nama_lengkap);

        // New team members get the supervisor as approval line; another approver is refused.
        $payload = [
            'nama_lengkap' => 'Anggota Baru',
            'area_id' => 1,
            'divisi_id' => 1,
            'jabatan_id' => $this->jabatanId('STAFF'),
            'username' => 'anggota_baru',
            'password' => 'rahasia-kuat-123',
        ];
        $this->actingAs($supervisor)->from('/user/create')->post('/user', [...$payload, 'approval_id' => $outsider->id])
            ->assertSessionHasErrors('approval_id');
        $this->assertDatabaseMissing('users', ['username' => 'anggota_baru']);

        $this->actingAs($supervisor)->post('/user', [...$payload, 'approval_id' => $supervisor->id])->assertRedirect('/user');
        $this->assertSame($supervisor->id, (int) User::where('username', 'anggota_baru')->value('approval_id'));
    }

    public function test_bulk_position_update(): void
    {
        $position = Position::create(['name' => 'SUPERVISOR TOKO']);
        $first = User::factory()->staff()->create(['area_id' => 1]);
        $second = User::factory()->staff()->create(['area_id' => 1]);
        $untouched = User::factory()->staff()->create(['area_id' => 1]);

        $this->actingAs($this->superAdmin())->from('/user')->post('/user/bulk', [
            'action' => 'position',
            'ids' => [$first->id, $second->id],
            'position_id' => $position->id,
        ])->assertRedirect('/user')->assertSessionHas('success');

        $this->assertSame($position->id, (int) $first->fresh()->position_id);
        $this->assertSame($position->id, (int) $second->fresh()->position_id);
        $this->assertNull($untouched->fresh()->position_id);

        $this->actingAs($this->superAdmin())->from('/user')->post('/user/bulk', ['action' => 'position', 'ids' => [$untouched->id]])
            ->assertSessionHasErrors('position_id');
    }

    public function test_bulk_update_is_refused_when_a_selected_user_is_out_of_scope(): void
    {
        $areaB = Area::create(['name' => 'PT AREA LAIN']);
        $scopedAdmin = $this->areaScopedAdmin(Area::findOrFail(1));
        $position = Position::create(['name' => 'KASIR']);
        $inArea = User::factory()->staff()->create(['area_id' => 1]);
        $outside = User::factory()->staff()->create(['area_id' => $areaB->id]);

        $this->actingAs($scopedAdmin)->postJson('/user/bulk', [
            'action' => 'position',
            'ids' => [$inArea->id, $outside->id],
            'position_id' => $position->id,
        ])->assertForbidden();

        $this->assertNull($inArea->fresh()->position_id);
        $this->assertNull($outside->fresh()->position_id);
    }

    public function test_bulk_approval_update_skips_cycles(): void
    {
        $boss = User::factory()->jabatan('MANAGER')->create(['area_id' => 1]);
        $lead = User::factory()->jabatan('TEAM LEADER')->create(['area_id' => 1, 'approval_id' => $boss->id]);
        $staff = User::factory()->staff()->create(['area_id' => 1]);

        $this->actingAs($this->superAdmin())->from('/user')->post('/user/bulk', [
            'action' => 'approval',
            'ids' => [$boss->id, $staff->id],
            'approval_id' => $lead->id,
        ])->assertRedirect('/user')->assertSessionHas('success');

        $this->assertNull($boss->fresh()->approval_id);
        $this->assertSame($lead->id, (int) $staff->fresh()->approval_id);
    }

    public function test_user_list_shows_one_field_per_column_and_keeps_the_actions_in_view(): void
    {
        $position = Position::create(['name' => 'KASIR']);
        User::factory()->staff()->create([
            'nama_lengkap' => 'KARYAWAN RINGKAS', 'username' => 'ringkas', 'employee_id' => '25.02.001',
            'no_hp' => '081234567890', 'email' => 'ringkas@example.com', 'area_id' => 1, 'divisi_id' => 1, 'position_id' => $position->id,
        ]);

        $response = $this->actingAs($this->superAdmin())->get('/user')->assertOk();
        $html = $response->getContent();

        $response->assertSeeInOrder(['Nama lengkap', 'Username', 'ID karyawan', 'No. HP', 'Email', 'Divisi', 'Area', 'Jabatan', 'Posisi', 'Approval line', 'Terakhir aktif', 'Aksi'])
            ->assertDontSee('Last Seen')
            ->assertDontSee('ringkas · 25.02.001')
            ->assertSee('col-sticky-end', false);

        // Tiap data di selnya sendiri.
        $this->assertMatchesRegularExpression('/<td data-col="username">\s*<span class="dt-truncate" title="ringkas">ringkas<\/span>/', $html);
        $this->assertStringContainsString('<td data-col="id_karyawan" class="dt-num">25.02.001</td>', $html);
        $this->assertStringContainsString('<td data-col="no_hp" class="dt-num">081234567890</td>', $html);
        $this->assertMatchesRegularExpression('/<td data-col="email">\s*<a href="mailto:ringkas@example.com"/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="divisi">\s*<span[^>]*>Test Division<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="area">\s*<span[^>]*>TEST AREA<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="posisi">\s*<span[^>]*>KASIR<\/span>/', $html);

        // Cakupan badan usaha hanya berarti untuk ADMIN, jadi kolomnya tersembunyi sampai dipilih dari tombol Kolom.
        $this->assertMatchesRegularExpression('/<td data-col="cakupan">\s*<span[^>]*>Semua badan usaha<\/span>/', $html);
        $this->assertStringContainsString('[data-table=user] table [data-col=cakupan]', $html);
    }

    public function test_archived_user_is_listed_in_archive_and_can_be_restored(): void
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => 'KARYAWAN DIARSIPKAN', 'username' => 'user_diarsipkan', 'area_id' => 1]);

        $this->actingAs($this->superAdmin())->delete("/user/{$user->id}")->assertRedirect('/user');
        $this->assertSoftDeleted($user);

        $active = User::factory()->staff()->create(['nama_lengkap' => 'KARYAWAN AKTIF', 'username' => 'user_aktif', 'area_id' => 1]);

        $this->actingAs($this->superAdmin())->get('/user?tab=arsip')
            ->assertOk()
            ->assertSee('KARYAWAN DIARSIPKAN')
            ->assertSee('Aktifkan')
            // Usernames are only rendered in the user table rows.
            ->assertSee('user_diarsipkan')
            ->assertDontSee('user_aktif');

        $this->actingAs($this->superAdmin())->patch("/user/{$user->id}/restore")
            ->assertRedirect(route('user.index', ['tab' => 'arsip']))
            ->assertSessionHas('success');
        $this->assertNotSoftDeleted($user);

        $this->actingAs($this->superAdmin())->get('/user?tab=arsip')->assertDontSee('user_diarsipkan');
    }

    public function test_user_cannot_archive_themselves(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->deleteJson("/user/{$admin->id}")->assertForbidden();
        $this->assertNotSoftDeleted($admin);
    }

    public function test_last_super_admin_cannot_be_demoted(): void
    {
        $admin = $this->superAdmin();
        $this->assertSame(1, User::role(Role::SUPER_ADMIN)->count());
        $other = User::factory()->admin()->create(['area_id' => 1]);
        $other->delete();

        // Super Admin yang diarsipkan tidak dihitung: akun ini tetap yang terakhir.
        $this->actingAs($admin)->from('/user')
            ->put("/user/{$admin->id}", $this->payloadFor($admin, ['roles' => [$this->roleId(Role::USER)]]))
            ->assertRedirect('/user')
            ->assertSessionHasErrors('roles');

        $admin->refresh();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isAdministrator());

        // Begitu ada Super Admin lain, ia boleh menurunkan Super Admin itu, tetapi tidak dirinya sendiri.
        $other->restore();
        $this->actingAs($admin)->from('/user')
            ->put("/user/{$admin->id}", $this->payloadFor($admin, ['roles' => [$this->roleId(Role::USER)]]))
            ->assertSessionHasErrors('roles');
        $this->assertTrue($admin->fresh()->isAdministrator());

        $this->actingAs($admin)
            ->put("/user/{$other->id}", $this->payloadFor($other, ['roles' => [$this->roleId(Role::USER)]]))
            ->assertRedirect('/user')
            ->assertSessionHas('success');
        $this->assertFalse($other->fresh()->isAdmin());
        $this->assertSame('ADMIN', $other->fresh()->jabatan->name);
    }

    public function test_granting_super_admin_needs_explicit_confirmation(): void
    {
        $employee = User::factory()->staff()->create(['area_id' => 1]);
        $roles = ['roles' => [$this->roleId(Role::SUPER_ADMIN)]];

        $this->actingAs($this->superAdmin())->from('/user')->put("/user/{$employee->id}", $this->payloadFor($employee, $roles))
            ->assertSessionHasErrors('confirm_global_access');
        $this->assertFalse($employee->fresh()->isAdministrator());

        $this->actingAs($this->superAdmin())->put("/user/{$employee->id}", $this->payloadFor($employee, [...$roles, 'confirm_global_access' => '1']))
            ->assertRedirect('/user')->assertSessionHas('success');
        $this->assertTrue($employee->fresh()->isAdministrator());
    }

    public function test_admin_role_needs_business_units_and_loses_them_when_the_role_is_removed(): void
    {
        $areaB = Area::create(['name' => 'PT CABANG DUA']);
        $employee = User::factory()->staff()->create(['area_id' => 1]);
        $admin = ['roles' => [$this->roleId(Role::USER), $this->roleId(Role::ADMIN)]];

        $this->actingAs($this->superAdmin())->from('/user')->put("/user/{$employee->id}", $this->payloadFor($employee, $admin))
            ->assertSessionHasErrors('data_access_areas');

        $this->actingAs($this->superAdmin())->put("/user/{$employee->id}", $this->payloadFor($employee, [...$admin, 'data_access_areas' => [1, $areaB->id]]))
            ->assertRedirect('/user');
        $employee = $employee->fresh();
        $this->assertTrue(DataAccessService::isAreaScopedAdmin($employee));
        $this->assertEqualsCanonicalizing([1, $areaB->id], DataAccessService::allowedAreaIds($employee));

        $this->actingAs($this->superAdmin())->put("/user/{$employee->id}", $this->payloadFor($employee, ['roles' => [$this->roleId(Role::USER)]]))
            ->assertRedirect('/user');
        $this->assertFalse($employee->fresh()->isAdmin());
        $this->assertSame(0, $employee->dataAccessAreas()->count());
    }

    public function test_dnd_sync_previews_then_creates_and_updates_users(): void
    {
        Storage::fake('local');
        config(['services.dnd.url' => 'https://dnd.test', 'services.dnd.token' => 'dnd-test-token']);

        $existing = User::factory()->staff()->create([
            'employee_id' => 'EMP-100',
            'username' => 'budi',
            'nama_lengkap' => 'BUDI LAMA',
            'area_id' => 1,
        ]);
        // Peran tambahan yang sudah diatur di aplikasi ini harus bertahan setelah sinkronisasi.
        $existing->assignRole(Role::TRAINER);
        $rolesBefore = $existing->fresh()->roles->pluck('name')->all();
        $usersBefore = User::count();

        $area = ['id' => 11, 'name' => 'PT DND JAKARTA'];
        $divisi = ['id' => 21, 'name' => 'SALES DND'];

        Http::fake([
            'dnd.test/api/v1/users*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'id' => 1, 'employee_id' => 'EMP-100', 'username' => 'budi', 'nama_lengkap' => 'Budi Baru',
                        'email' => 'budi@dnd.test', 'no_hp' => '081299990101',
                        'role' => ['id' => 5, 'name' => 'MANAGER'], 'area' => $area, 'divisi' => $divisi,
                        'position' => ['id' => 31, 'name' => 'SALES MANAGER'], 'supervisor' => null,
                    ],
                    [
                        'id' => 2, 'employee_id' => 'EMP-200', 'username' => 'siti', 'nama_lengkap' => 'Siti Dnd',
                        'email' => 'siti@dnd.test', 'no_hp' => '+6281299990102',
                        'role' => ['id' => 2, 'name' => 'STAFF'], 'area' => $area, 'divisi' => $divisi,
                        'position' => ['id' => 32, 'name' => 'SALES EXECUTIVE'],
                        'supervisor' => ['id' => 1, 'nama_lengkap' => 'Budi Baru', 'username' => 'budi', 'employee_id' => 'EMP-100'],
                    ],
                    [
                        'id' => 3, 'employee_id' => 'EMP-300', 'username' => 'dnd_admin', 'nama_lengkap' => 'Admin Dnd',
                        'email' => null, 'no_hp' => null,
                        'role' => ['id' => 1, 'name' => 'ADMIN'], 'area' => $area, 'divisi' => $divisi,
                        'position' => null, 'supervisor' => null,
                    ],
                    [
                        'id' => 4, 'employee_id' => 'EMP-400', 'username' => 'andi', 'nama_lengkap' => 'Andi Dnd',
                        'email' => null, 'no_hp' => null,
                        'role' => ['id' => 9, 'name' => 'Supervisor Gudang'], 'area' => $area, 'divisi' => $divisi,
                        'position' => null,
                        'supervisor' => ['id' => 2, 'nama_lengkap' => 'Siti Dnd', 'username' => 'siti', 'employee_id' => 'EMP-200'],
                    ],
                ],
                'meta' => ['last_page' => 1],
            ]),
            'dnd.test/api/v1/master/areas*' => Http::response(['success' => true, 'data' => [$area]]),
            'dnd.test/api/v1/master/divisis*' => Http::response(['success' => true, 'data' => [$divisi]]),
            'dnd.test/api/v1/master/positions*' => Http::response(['success' => true, 'data' => [
                ['id' => 31, 'name' => 'SALES MANAGER'], ['id' => 32, 'name' => 'SALES EXECUTIVE'],
            ]]),
            'dnd.test/api/v1/master/roles*' => Http::response(['success' => true, 'data' => [
                ['id' => 1, 'name' => 'ADMIN'], ['id' => 2, 'name' => 'STAFF'], ['id' => 5, 'name' => 'MANAGER'], ['id' => 9, 'name' => 'Supervisor Gudang'],
            ]]),
        ]);

        // 1. Preview: fetches DnD, stores a snapshot and changes nothing yet.
        $preview = $this->actingAs($this->superAdmin())->post('/user/sync-dnd');
        $preview->assertRedirect();
        $this->assertMatchesRegularExpression('#/user/sync-dnd/([0-9a-f-]{36})$#', $preview->headers->get('Location'));
        preg_match('#/user/sync-dnd/([0-9a-f-]{36})$#', $preview->headers->get('Location'), $matches);
        $token = $matches[1];

        Storage::disk('local')->assertExists("dnd-sync/{$token}.json");
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://dnd.test/api/v1/users')
            && $request->hasHeader('Authorization', 'Bearer dnd-test-token'));
        $this->assertSame($usersBefore, User::count());
        $this->assertDatabaseMissing('areas', ['name' => 'PT DND JAKARTA']);
        $this->assertSame('BUDI LAMA', $existing->fresh()->nama_lengkap);

        $this->actingAs($this->superAdmin())->get("/user/sync-dnd/{$token}")
            ->assertOk()
            ->assertSee('SITI DND')
            ->assertSee('PT DND JAKARTA');

        // 2. Process (queued; the sync queue runs it inline): masters, users, jabatan and approval lines are applied.
        $this->actingAs($this->superAdmin())->post('/user/sync-dnd/process', ['token' => $token])
            ->assertRedirect('/user')
            ->assertSessionHas('info');

        Storage::disk('local')->assertMissing("dnd-sync/{$token}.json");
        $notification = $this->superAdmin()->notifications()->first();
        $this->assertSame('Sinkronisasi DnD selesai', $notification->data['title']);
        $this->assertStringContainsString('Baru: 3, diperbarui: 1', $notification->data['message']);

        $newArea = Area::where('name', 'PT DND JAKARTA')->firstOrFail();
        $newDivisi = Divisi::where('name', 'SALES DND')->firstOrFail();
        $this->assertTrue(Position::where('name', 'SALES MANAGER')->exists());
        $this->assertTrue(Position::where('name', 'SALES EXECUTIVE')->exists());
        // Jabatan baru dari DnD masuk ke master Jabatan, bukan menjadi peran akses.
        $this->assertTrue(Jabatan::where('name', 'SUPERVISOR GUDANG')->exists());
        $this->assertFalse(Role::where('name', 'SUPERVISOR GUDANG')->exists());

        $this->assertSame($usersBefore + 3, User::count());

        // Existing user matched by employee ID is updated.
        $budi = $existing->fresh();
        $this->assertSame('BUDI BARU', $budi->nama_lengkap);
        $this->assertSame('budi@dnd.test', $budi->email);
        $this->assertSame('081299990101', $budi->no_hp);
        $this->assertSame($newArea->id, (int) $budi->area_id);
        $this->assertSame($newDivisi->id, (int) $budi->divisi_id);
        $this->assertSame('SALES MANAGER', $budi->position->name);
        $this->assertSame('MANAGER', $budi->jabatan->name);
        // Sinkronisasi hanya mengganti jabatan; peran aksesnya tidak tersentuh.
        $this->assertSame($rolesBefore, $budi->roles->pluck('name')->all());

        // New users are created, supervisors mapped to approval_id.
        $siti = User::where('username', 'siti')->firstOrFail();
        $this->assertSame('EMP-200', $siti->employee_id);
        $this->assertSame('SITI DND', $siti->nama_lengkap);
        $this->assertSame('081299990102', $siti->no_hp);
        $this->assertSame('STAFF', $siti->jabatan->name);
        $this->assertSame('SALES EXECUTIVE', $siti->position->name);
        $this->assertSame($budi->id, (int) $siti->approval_id);

        $andi = User::where('username', 'andi')->firstOrFail();
        $this->assertSame('SUPERVISOR GUDANG', $andi->jabatan->name);
        $this->assertSame($siti->id, (int) $andi->approval_id);

        // ADMIN di DnD hanya menjadi jabatan: tidak ada peran admin yang ikut diberikan.
        $dndAdmin = User::where('username', 'dnd_admin')->firstOrFail();
        $this->assertSame('ADMIN', $dndAdmin->jabatan->name);
        $this->assertSame([Role::USER], $dndAdmin->roles->pluck('name')->all());
        $this->assertFalse($dndAdmin->isAdmin());
        $this->assertSame(0, $dndAdmin->dataAccessAreas()->count());

        // The local super admin is untouched.
        $this->assertTrue($this->superAdmin()->isAdministrator());
    }

    public function test_dnd_sync_is_reserved_for_super_admins(): void
    {
        Storage::fake('local');
        config(['services.dnd.url' => 'https://dnd.test', 'services.dnd.token' => 'dnd-test-token']);
        Http::fake(['dnd.test/*' => Http::response(['success' => true, 'data' => [], 'meta' => ['last_page' => 1]])]);

        $scopedAdmin = $this->areaScopedAdmin(Area::findOrFail(1));

        $this->actingAs($scopedAdmin)->postJson('/user/sync-dnd')->assertForbidden();
        $this->actingAs($scopedAdmin)->postJson('/user/sync-dnd/process', ['token' => '00000000-0000-0000-0000-000000000000'])->assertForbidden();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'dnd.test'));
    }

    public function test_talenta_json_without_passwords_creates_new_users_and_updates_existing_contacts(): void
    {
        $existing = User::factory()->staff()->create(['employee_id' => 'EMP-OLD', 'nama_lengkap' => 'KARYAWAN LAMA']);
        User::factory()->staff()->create(['username' => 'budisantoso']);

        $talenta = ['data' => ['data' => [
            ['id_employee' => 'EMP-OLD', 'first_name' => 'Karyawan', 'last_name' => 'Lama', 'email' => 'lama@example.com', 'mobile_phone' => '+62 812-1111-0001'],
            ['id_employee' => 'EMP-NEW1', 'first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi@example.com', 'mobile_phone' => '081211110002', 'organization' => 'Finance', 'title' => 'Staff Accounting'],
            ['id_employee' => 'EMP-NEW2', 'first_name' => 'Siti', 'last_name' => 'Aminah', 'mobile_phone' => '12345', 'organization' => 'Finance', 'title' => 'Staff Accounting'],
        ]]];

        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('list-employee.json', json_encode($talenta));

        $this->actingAs($this->superAdmin())->post('/user/import-json', ['file' => $file])
            ->assertRedirect('/user')
            ->assertSessionHas('info');

        // The upload is processed in the background, reported as a notification, then removed.
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame('Import JSON selesai', $this->superAdmin()->notifications()->first()->data['title']);

        $this->assertSame('lama@example.com', $existing->fresh()->email);
        $this->assertSame('081211110001', $existing->fresh()->no_hp);

        $budi = User::where('employee_id', 'EMP-NEW1')->first();
        $this->assertSame('BUDI SANTOSO', $budi->nama_lengkap);
        $this->assertSame('budisantoso2', $budi->username);
        $this->assertSame('FINANCE', $budi->divisi->name);
        $this->assertSame('STAFF ACCOUNTING', $budi->position->name);
        $this->assertSame('STAFF', $budi->jabatan->name);

        // Nomor tidak valid dilewati; user tetap dibuat dengan divisi/posisi yang sama (tidak duplikat master).
        $siti = User::where('employee_id', 'EMP-NEW2')->first();
        $this->assertNull($siti->no_hp);
        $this->assertSame($budi->divisi_id, $siti->divisi_id);
        $this->assertSame(1, Position::where('name', 'STAFF ACCOUNTING')->count());
    }
}
