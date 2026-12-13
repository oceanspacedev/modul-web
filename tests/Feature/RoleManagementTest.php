<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\PermissionCatalog;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Halaman Peran & Hak Akses (/roles): peran akses sistem ala filament-shield. Peran bukan jabatan; hak aksesnya
 * dipilih per tab (Data, Halaman, Khusus), dan satu pengguna boleh memegang beberapa peran.
 */
class RoleManagementTest extends TestCase
{
    private function admin(): User
    {
        return User::where('username', 'admin')->first();
    }

    private function role(string $name, array $permissions = []): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        return $role;
    }

    /**
     * Pengelola peran yang bukan Super Admin.
     */
    private function roleManager(array $extra = []): User
    {
        $this->role('Pengelola Peran', [...PermissionCatalog::of('Role', 'ViewAny', 'View', 'Create', 'Update', 'Delete', 'Assign'), 'ViewAny:User', 'Update:User', ...$extra]);

        return User::factory()->jabatan('MANAGER')->roles(Role::USER, 'Pengelola Peran')->create(['area_id' => 1]);
    }

    public function test_index_lists_system_roles_first_with_counts(): void
    {
        $this->role('Auditor', ['View:Dashboard', 'ViewAny:Training']);
        User::factory()->staff()->count(2)->create();

        $response = $this->actingAs($this->admin())->get('/roles')->assertOk();

        $response->assertSee('Peran &amp; Hak Akses', false)
            ->assertSee('Peran bukan jabatan karyawan')
            ->assertSee('Tambah Peran')
            ->assertSee('data-table="peran"', false)
            ->assertSeeInOrder([Role::SUPER_ADMIN, 'Sistem', Role::ADMIN, Role::USER, 'Auditor', Role::OD_LEADER, Role::TRAINER])
            // Jabatan tidak lagi tampil sebagai peran.
            ->assertDontSee('TEAM LEADER')
            ->assertDontSee('Matriks Hak Akses');

        $roles = $response->viewData('roles')->keyBy('name');
        $this->assertSame(2, $roles['Auditor']->permissions_count);
        $this->assertSame(1, $roles[Role::SUPER_ADMIN]->users_count);
        $this->assertSame(2, $roles[Role::USER]->users_count);

        $names = fn (array $query) => $this->actingAs($this->admin())->get(route('roles.index', $query))->assertOk()->viewData('roles')->pluck('name')->all();
        $this->assertSame(['Auditor'], $names(['search' => 'audit']));
        $this->assertSame(Role::SYSTEM, $names(['jenis' => 'sistem']));
        $this->assertNotContains(Role::USER, $names(['jenis' => 'buatan']));
        $this->assertSame([Role::SUPER_ADMIN, Role::USER], $names(['pengguna' => 'ada']));
        $this->assertSame(Role::ADMIN, $names(['sort' => 'hak_akses', 'arah' => 'desc'])[1]);
        $this->assertSame(Role::SUPER_ADMIN, $names(['sort' => 'hak_akses', 'arah' => 'desc'])[0]);
    }

    public function test_form_groups_every_catalog_permission_into_tabs(): void
    {
        $html = $this->actingAs($this->admin())->get('/roles/create')->assertOk()
            ->assertSee('Tambah Peran')
            ->assertSee('Pilih semua')
            ->assertSee('data-perm-all', false)
            ->assertSee('data-perm-search', false)
            ->assertSeeInOrder(['id="perm-tab-resources"', 'Data', 'id="perm-tab-pages"', 'Halaman', 'id="perm-tab-custom"', 'Khusus'], false)
            ->assertSee('Membuat pelatihan')
            ->assertSee('OD Report: leader')
            ->getContent();

        foreach (PermissionCatalog::names() as $permission) {
            $this->assertSame(1, substr_count($html, 'name="permissions[]" value="'.$permission.'"'), "Kotak centang {$permission} harus ada tepat satu.");
        }
        $this->assertSame(count(PermissionCatalog::resources()) + 2, substr_count($html, 'data-perm-section-all>Pilih semua</button>'));
        $this->assertSame(0, substr_count($html, 'data-perm checked'));
    }

    public function test_store_creates_a_role_with_the_selected_permissions(): void
    {
        $this->actingAs($this->admin())->post('/roles', [
            'name' => '  Admin   Pelatihan ',
            'permissions' => ['ViewAny:Training', 'View:Training', 'View:Dashboard', 'Access:OdReport'],
        ])->assertSessionHas('success');

        $role = Role::where('name', 'Admin Pelatihan')->sole();
        $this->assertEqualsCanonicalizing(['ViewAny:Training', 'View:Training', 'View:Dashboard', 'Access:OdReport'], $role->permissions->pluck('name')->all());
        $this->assertFalse($role->isSystem());

        $this->actingAs($this->admin())->get("/roles/{$role->id}")->assertOk()
            ->assertSee('Admin Pelatihan')
            ->assertSee('4 dari '.count(PermissionCatalog::names()))
            ->assertSee('Membuka Jadwal Pelatihan dan Akun Meeting')
            ->assertDontSee('Membuat pelatihan');
    }

    public function test_store_rejects_unknown_permissions_and_duplicate_names(): void
    {
        $this->actingAs($this->admin())->from('/roles/create')->post('/roles', ['name' => 'Peran Aneh', 'permissions' => ['Hack:Everything']])
            ->assertRedirect('/roles/create')->assertSessionHasErrors('permissions.0');
        $this->assertFalse(Role::where('name', 'Peran Aneh')->exists());
        $this->assertFalse(Permission::where('name', 'Hack:Everything')->exists());

        // Nama unik tanpa membedakan huruf besar/kecil, termasuk terhadap peran sistem.
        foreach (['TRAINER', 'super admin', ''] as $name) {
            $this->actingAs($this->admin())->from('/roles/create')->post('/roles', ['name' => $name])
                ->assertRedirect('/roles/create')->assertSessionHasErrors('name');
        }
        $this->assertSame(1, Role::whereRaw('LOWER(name) = ?', ['trainer'])->count());
    }

    public function test_permission_rows_are_created_on_first_use(): void
    {
        Permission::where('name', 'Delete:VideoComment')->delete();

        $this->actingAs($this->admin())->post('/roles', ['name' => 'Moderator', 'permissions' => ['Delete:VideoComment']])->assertSessionHas('success');

        $this->assertTrue(Role::findByName('Moderator', 'web')->hasPermissionTo('Delete:VideoComment'));
    }

    public function test_update_syncs_permissions_and_renames_custom_roles(): void
    {
        $role = $this->role('Auditor', ['View:Dashboard', 'ViewAny:Training']);

        $this->actingAs($this->admin())->get("/roles/{$role->id}/edit")->assertOk()
            ->assertSee('Edit Peran')
            ->assertSee('value="View:Dashboard" id="perm-view-dashboard"', false)
            ->assertSeeInOrder(['name="permissions[]" value="ViewAny:Training"', 'checked'], false);

        $this->actingAs($this->admin())->put("/roles/{$role->id}", ['name' => 'Auditor Internal', 'permissions' => ['ViewAny:User']])
            ->assertRedirect("/roles/{$role->id}")->assertSessionHas('success');

        $role->refresh();
        $this->assertSame('Auditor Internal', $role->name);
        $this->assertSame(['ViewAny:User'], $role->permissions->pluck('name')->all());

        // Tanpa centang sama sekali: semua hak aksesnya dicabut.
        $this->actingAs($this->admin())->put("/roles/{$role->id}", ['name' => 'Auditor Internal'])->assertSessionHas('success');
        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_system_roles_are_protected(): void
    {
        $user = Role::findByName(Role::USER, 'web');
        $superAdmin = Role::findByName(Role::SUPER_ADMIN, 'web');

        // Hak akses peran sistem boleh diubah, namanya tidak.
        $this->actingAs($this->admin())->from("/roles/{$user->id}/edit")->put("/roles/{$user->id}", ['name' => 'Karyawan', 'permissions' => ['View:Dashboard']])
            ->assertSessionHas('error');
        $this->assertSame(Role::USER, $user->fresh()->name);
        $this->actingAs($this->admin())->put("/roles/{$user->id}", ['name' => Role::USER, 'permissions' => ['View:Dashboard']])->assertSessionHas('success');
        $this->assertSame(['View:Dashboard'], $user->fresh()->permissions->pluck('name')->all());

        // Super Admin tidak bisa diubah sama sekali, bahkan oleh Super Admin.
        $this->actingAs($this->admin())->get("/roles/{$superAdmin->id}/edit")->assertRedirect("/roles/{$superAdmin->id}")->assertSessionHas('info');
        $this->actingAs($this->admin())->put("/roles/{$superAdmin->id}", ['name' => Role::SUPER_ADMIN, 'permissions' => []])->assertSessionHas('error');
        $this->actingAs($this->admin())->get("/roles/{$superAdmin->id}")->assertOk()->assertSee('Semua')->assertDontSee('Edit Hak Akses');

        // Tidak ada peran sistem yang bisa dihapus, lewat tombol maupun hapus massal maupun langsung dari model.
        foreach (Role::SYSTEM as $name) {
            $role = Role::findByName($name, 'web');
            $this->actingAs($this->admin())->from('/roles')->delete("/roles/{$role->id}")->assertSessionHas('error');
            $this->assertFalse($role->delete());
            $role->update(['name' => 'Ganti Nama']);
            $this->assertSame($name, $role->fresh()->name);
        }
        $this->assertSame(count(Role::SYSTEM), Role::whereIn('name', Role::SYSTEM)->count());
    }

    public function test_only_super_admin_edits_the_admin_roles(): void
    {
        $manager = $this->roleManager();
        $admin = Role::findByName(Role::ADMIN, 'web');
        $trainer = Role::findByName(Role::TRAINER, 'web');

        $this->actingAs($manager)->get('/roles')->assertOk();
        $this->actingAs($manager)->get("/roles/{$admin->id}/edit")->assertSessionHas('error');
        $this->actingAs($manager)->put("/roles/{$admin->id}", ['name' => Role::ADMIN, 'permissions' => []])->assertSessionHas('error');
        $this->assertSame(count(PermissionCatalog::names()), $admin->permissions()->count());

        // Peran lain boleh ia ubah.
        $this->actingAs($manager)->put("/roles/{$trainer->id}", ['name' => Role::TRAINER, 'permissions' => ['ViewAny:Training']])->assertSessionHas('success');
        $this->assertSame(['ViewAny:Training'], $trainer->fresh()->permissions->pluck('name')->all());

        // Super Admin boleh mengubah hak akses peran Admin.
        $this->actingAs($this->admin())->put("/roles/{$admin->id}", ['name' => Role::ADMIN, 'permissions' => ['View:Dashboard']])->assertSessionHas('success');
        $this->assertSame(['View:Dashboard'], $admin->fresh()->permissions->pluck('name')->all());
    }

    public function test_roles_page_is_closed_without_role_permissions(): void
    {
        $staff = User::factory()->staff()->create();
        $role = $this->role('Auditor');

        $this->actingAs($staff)->get('/roles')->assertSessionHas('error');
        $this->actingAs($staff)->get("/roles/{$role->id}")->assertSessionHas('error');
        $this->actingAs($staff)->post('/roles', ['name' => 'Peran Liar'])->assertSessionHas('error');
        $this->actingAs($staff)->delete("/roles/{$role->id}")->assertSessionHas('error');
        $this->assertFalse(Role::where('name', 'Peran Liar')->exists());
        $this->assertModelExists($role);

        // Boleh melihat saja: tanpa tombol tambah, edit, hapus.
        $viewer = User::factory()->staff()->roles($this->role('Pengamat Peran', ['ViewAny:Role', 'View:Role'])->name)->create();
        $this->actingAs($viewer)->get('/roles')->assertOk()->assertDontSee('Tambah Peran')->assertDontSee('>Hapus</button>', false)->assertDontSee('>Edit</a>', false);
        $this->actingAs($viewer)->get("/roles/{$role->id}")->assertOk()->assertDontSee('Tambah Pengguna')->assertDontSee('Hapus Peran');
        $this->actingAs($viewer)->get("/roles/{$role->id}/edit")->assertSessionHas('error');
    }

    public function test_roles_in_use_cannot_be_deleted_and_bulk_delete_skips_them(): void
    {
        $unused = $this->role('Tidak Dipakai');
        $spare = $this->role('Cadangan');
        $used = $this->role('Dipakai');
        $archived = $this->role('Dipakai Arsip');
        User::factory()->staff()->create()->assignRole($used);
        tap(User::factory()->staff()->create(), fn (User $user) => $user->assignRole($archived))->delete();

        $this->actingAs($this->admin())->from('/roles')->delete("/roles/{$used->id}")->assertSessionHas('error');
        // Pengguna yang diarsipkan masih memegang perannya, jadi peran itu juga belum boleh dihapus.
        $this->actingAs($this->admin())->from('/roles')->delete("/roles/{$archived->id}")->assertSessionHas('error');
        $this->assertModelExists($used);
        $this->assertModelExists($archived);

        $this->actingAs($this->admin())->delete("/roles/{$unused->id}")->assertRedirect('/roles')->assertSessionHas('success');
        $this->assertModelMissing($unused);

        $userRole = Role::findByName(Role::USER, 'web');
        $this->actingAs($this->admin())->post('/roles/bulk-delete', ['ids' => [$spare->id, $used->id, $userRole->id]])
            ->assertRedirect('/roles')->assertSessionHas('success');
        $this->assertStringContainsString('1 peran dihapus', session('success'));
        $this->assertStringContainsString('Dipakai', session('success'));
        $this->assertStringContainsString(Role::USER, session('success'));
        $this->assertModelMissing($spare);
        $this->assertModelExists($used);
        $this->assertModelExists($userRole);
    }

    public function test_duplicate_prefills_a_new_role_with_the_source_permissions(): void
    {
        $trainer = Role::findByName(Role::TRAINER, 'web');

        $html = $this->actingAs($this->admin())->get(route('roles.create', ['dari' => $trainer->id]))->assertOk()
            ->assertSee('disalin dari peran')
            ->getContent();

        $this->assertSame($trainer->permissions()->count(), substr_count($html, 'data-perm checked'));
        $this->assertStringNotContainsString('value="Trainer"', $html);
    }

    public function test_members_are_added_and_removed_from_the_role_page(): void
    {
        $role = $this->role('Auditor', ['ViewAny:Training']);
        $budi = User::factory()->staff()->create(['nama_lengkap' => 'BUDI ANGGOTA', 'username' => 'budi.anggota', 'area_id' => 1]);
        $sari = User::factory()->staff()->create(['nama_lengkap' => 'SARI CALON', 'username' => 'sari.calon', 'area_id' => 1]);
        $budi->assignRole($role);

        $this->actingAs($this->admin())->get("/roles/{$role->id}")->assertOk()
            ->assertSee('Pengguna dengan Peran Ini')
            ->assertSee('BUDI ANGGOTA')
            ->assertDontSee('SARI CALON')
            ->assertSee('Tambah Pengguna');

        // Kotak cari hanya menawarkan pengguna yang belum memegang peran ini.
        $this->actingAs($this->admin())->getJson(route('roles.members.search', [$role, 'q' => 'calon']))->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', $sari->id);
        $this->actingAs($this->admin())->getJson(route('roles.members.search', [$role, 'q' => 'anggota']))->assertJsonCount(0, 'results');

        $this->actingAs($this->admin())->post("/roles/{$role->id}/members", ['user_id' => $sari->id])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([Role::USER, 'Auditor'], $sari->fresh()->roles->pluck('name')->all());
        $this->assertTrue($sari->fresh()->can('ViewAny:Training'));

        $this->actingAs($this->admin())->delete("/roles/{$role->id}/members/{$sari->id}")->assertSessionHas('success');
        $this->assertSame([Role::USER], $sari->fresh()->roles->pluck('name')->all());

        // Peran terakhir dicabut: kembali ke peran dasar, tidak pernah tanpa peran.
        $budi->syncRoles([$role]);
        $this->actingAs($this->admin())->delete("/roles/{$role->id}/members/{$budi->id}")->assertSessionHas('success');
        $this->assertSame([Role::USER], $budi->fresh()->roles->pluck('name')->all());

        $userRole = Role::findByName(Role::USER, 'web');
        $this->actingAs($this->admin())->from("/roles/{$userRole->id}")->delete("/roles/{$userRole->id}/members/{$budi->id}")->assertSessionHas('error');
        $this->assertSame([Role::USER], $budi->fresh()->roles->pluck('name')->all());
    }

    public function test_member_changes_respect_who_the_actor_may_manage(): void
    {
        $manager = $this->roleManager();
        $role = $this->role('Auditor');
        $otherArea = Area::create(['name' => 'PT LUAR CAKUPAN']);
        $teamMember = User::factory()->staff()->create(['nama_lengkap' => 'ANGGOTA TIM', 'area_id' => 1, 'approval_id' => $manager->id]);
        $outsider = User::factory()->staff()->create(['nama_lengkap' => 'ORANG LUAR', 'area_id' => $otherArea->id]);
        $outsider->assignRole($role);

        // Atasan hanya mengatur peran anggota timnya, dan hanya melihat anggota peran yang memang terlihat olehnya.
        $this->actingAs($manager)->post("/roles/{$role->id}/members", ['user_id' => $teamMember->id])->assertSessionHas('success');
        $this->assertTrue($teamMember->fresh()->hasRole($role));
        $this->actingAs($manager)->post("/roles/{$role->id}/members", ['user_id' => $outsider->id])->assertSessionHas('error');
        $this->actingAs($manager)->delete("/roles/{$role->id}/members/{$outsider->id}")->assertSessionHas('error');
        $this->assertTrue($outsider->fresh()->hasRole($role));

        $this->actingAs($manager)->get("/roles/{$role->id}")->assertOk()->assertSee('ANGGOTA TIM')->assertDontSee('ORANG LUAR');
        $this->actingAs($manager)->getJson(route('roles.members.search', [$role, 'q' => 'luar']))->assertJsonCount(0, 'results');
    }

    public function test_admin_roles_are_only_granted_by_a_super_admin_and_one_always_remains(): void
    {
        $manager = $this->roleManager();
        $adminRole = Role::findByName(Role::ADMIN, 'web');
        $superRole = Role::findByName(Role::SUPER_ADMIN, 'web');
        $teamMember = User::factory()->staff()->create(['area_id' => 1, 'approval_id' => $manager->id]);

        foreach ([$adminRole, $superRole] as $role) {
            $this->actingAs($manager)->post("/roles/{$role->id}/members", ['user_id' => $teamMember->id])->assertSessionHas('error');
            $this->actingAs($manager)->getJson(route('roles.members.search', $role))->assertForbidden();
        }
        $this->assertFalse($teamMember->fresh()->isAdmin());

        // Super Admin menjadikannya Admin: badan usahanya dibatasi ke areanya sendiri (fail closed).
        $this->actingAs($this->admin())->post("/roles/{$adminRole->id}/members", ['user_id' => $teamMember->id])->assertSessionHas('success');
        $teamMember = $teamMember->fresh();
        $this->assertTrue($teamMember->isAdmin());
        $this->assertFalse($teamMember->isAdministrator());
        $this->assertSame([1], $teamMember->dataAccessAreas()->pluck('areas.id')->map(fn ($id) => (int) $id)->all());

        // Akun admin tidak lagi bisa diatur pengelola peran biasa.
        $this->actingAs($manager)->delete("/roles/{$adminRole->id}/members/{$teamMember->id}")->assertSessionHas('error');
        $this->assertTrue($teamMember->fresh()->isAdmin());

        // Super Admin terakhir tidak bisa dikeluarkan, dan tidak ada yang bisa mengeluarkan dirinya sendiri.
        $this->actingAs($this->admin())->from("/roles/{$superRole->id}")->delete("/roles/{$superRole->id}/members/{$this->admin()->id}")->assertSessionHas('error');
        $second = User::factory()->admin()->create(['area_id' => 1]);
        $this->actingAs($this->admin())->from("/roles/{$superRole->id}")->delete("/roles/{$superRole->id}/members/{$this->admin()->id}")->assertSessionHas('error');
        $this->assertTrue($this->admin()->isAdministrator());
        $this->actingAs($this->admin())->delete("/roles/{$superRole->id}/members/{$second->id}")->assertSessionHas('success');
        $this->assertFalse($second->fresh()->isAdministrator());
        $this->assertSame([Role::USER], $second->fresh()->roles->pluck('name')->all());
    }

    public function test_access_commands_sync_the_catalog_and_promote_a_user(): void
    {
        Permission::where('name', 'Assign:Role')->delete();
        Permission::create(['name' => 'Usang:Fitur', 'guard_name' => 'web']);

        $this->artisan('access:sync')->assertSuccessful()->expectsOutputToContain('Assign:Role');
        $this->assertTrue(Permission::where('name', 'Assign:Role')->exists());
        $this->assertTrue(Permission::where('name', 'Usang:Fitur')->exists());

        $this->artisan('access:sync --prune')->assertSuccessful()->expectsOutputToContain('Usang:Fitur');
        $this->assertFalse(Permission::where('name', 'Usang:Fitur')->exists());

        $staff = User::factory()->staff()->create(['username' => 'calon.super']);
        $this->artisan('access:super-admin calon.super')->assertSuccessful();
        $this->assertTrue($staff->fresh()->isAdministrator());
        $this->assertEqualsCanonicalizing([Role::USER, Role::SUPER_ADMIN], $staff->fresh()->roles->pluck('name')->all());
        $this->artisan('access:super-admin tidak.ada')->assertFailed();
    }
}
