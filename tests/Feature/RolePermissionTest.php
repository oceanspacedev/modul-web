<?php

namespace Tests\Feature;

use App\Models\Jabatan;
use App\Models\Role;
use App\Models\Training;
use App\Models\User;
use App\Models\Video;
use App\Support\Access\PermissionCatalog;
use Tests\TestCase;

/**
 * Hak akses datang dari peran sistem (bukan jabatan) dan benar-benar membatasi route, tombol, dan menu.
 * Halaman pengelolaan perannya sendiri diuji di RoleManagementTest.
 */
class RolePermissionTest extends TestCase
{
    private function admin(): User
    {
        return User::where('username', 'admin')->first();
    }

    private function roleId(string $name): int
    {
        return Role::findByName($name, 'web')->id;
    }

    /**
     * Pengguna dengan satu peran buatan yang hanya membawa hak akses yang diberikan.
     *
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions, array $attributes = []): User
    {
        $role = Role::create(['name' => 'Uji '.fake()->unique()->word().' '.rand(100, 999), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        return User::factory()->staff()->roles($role->name)->create(['area_id' => 1, ...$attributes]);
    }

    public function test_seeded_roles_have_expected_permissions(): void
    {
        $user = Role::findByName(Role::USER, 'web');
        foreach (['View:Dashboard', 'ViewAny:Video', 'Create:VideoComment', 'View:MyTrainings', 'ViewAny:Document', 'View:Document', 'View:MyLearningModules'] as $permission) {
            $this->assertTrue($user->hasPermissionTo($permission), "Peran User belum punya {$permission}");
        }
        $this->assertFalse($user->hasPermissionTo('ViewAny:Training'));
        $this->assertFalse($user->hasPermissionTo('ViewAny:User'));
        $this->assertFalse($user->hasPermissionTo('Access:OdReport'));

        $trainer = Role::findByName(Role::TRAINER, 'web');
        $this->assertTrue($trainer->hasPermissionTo('Update:Training'));
        $this->assertTrue($trainer->hasPermissionTo('Create:Document'));
        $this->assertFalse($trainer->hasPermissionTo('ViewAny:User'));

        $this->assertTrue(Role::findByName(Role::OD_STAFF, 'web')->hasPermissionTo('Access:OdReport'));
        $this->assertFalse(Role::findByName(Role::OD_STAFF, 'web')->hasPermissionTo('Manage:OdReport'));
        $this->assertTrue(Role::findByName(Role::OD_LEADER, 'web')->hasPermissionTo('Manage:OdReport'));

        // Admin membawa semua hak akses katalog; Super Admin tidak perlu baris apa pun karena lolos lewat Gate::before.
        $this->assertSame(count(PermissionCatalog::names()), Role::findByName(Role::ADMIN, 'web')->permissions()->count());
        $this->assertSame(0, Role::findByName(Role::SUPER_ADMIN, 'web')->permissions()->count());
        $this->assertTrue($this->admin()->can('Delete:Role'));
        $this->assertTrue($this->admin()->can('hak-akses-yang-belum-ada'));
    }

    public function test_every_catalog_permission_has_a_unique_name_and_exists_after_seeding(): void
    {
        $names = PermissionCatalog::names();

        $this->assertSame($names, array_values(array_unique($names)));
        $this->assertSame(array_sum(PermissionCatalog::counts()), count($names));
        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^[A-Z][A-Za-z]+:[A-Z][A-Za-z]+$/', $name);
            $this->assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => 'web']);
        }
    }

    public function test_jabatan_carries_no_access_and_new_users_get_the_basic_role(): void
    {
        $manager = User::factory()->jabatan('MANAGER')->create();
        $staff = User::factory()->staff()->create();

        // Jabatan berbeda, peran sama: hak aksesnya persis sama.
        $this->assertSame([Role::USER], $manager->roles->pluck('name')->all());
        $this->assertSame([Role::USER], $staff->roles->pluck('name')->all());
        $this->assertSame('MANAGER', $manager->jabatan->name);
        $this->assertFalse($manager->can('ViewAny:Training'));
        $this->assertFalse(Role::where('name', 'MANAGER')->exists());
        $this->assertTrue(Jabatan::where('name', 'MANAGER')->exists());
    }

    public function test_role_permissions_enforce_route_access(): void
    {
        $staffUser = User::factory()->staff()->create();

        $this->actingAs($staffUser)->get('/training')->assertSessionHas('error');

        // Peran Trainer ditambahkan di samping peran dasarnya; hak aksesnya digabung.
        $staffUser->assignRole(Role::TRAINER);

        $this->actingAs($staffUser->fresh())->get('/training')->assertOk();
        $this->actingAs($staffUser->fresh())->get('/dashboard')->assertOk();
    }

    public function test_each_training_action_follows_its_own_permission(): void
    {
        $training = Training::create([
            'title' => 'Pelatihan Baca Saja', 'trainer_id' => $this->admin()->id, 'training_date' => now()->addDay()->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:30', 'setup_completed_at' => now(),
        ]);
        $viewer = $this->userWith(['ViewAny:Training', 'View:Training']);

        $this->actingAs($viewer)->get('/training')->assertOk();
        $this->actingAs($viewer)->get("/training/{$training->id}")->assertOk();
        $this->actingAs($viewer)->get('/training/create')->assertSessionHas('error');
        $this->actingAs($viewer)->get("/training/{$training->id}/edit")->assertSessionHas('error');
        $this->actingAs($viewer)->delete("/training/{$training->id}")->assertSessionHas('error');
        $this->assertModelExists($training);

        $editor = $this->userWith(['ViewAny:Training', 'View:Training', 'Update:Training']);
        $this->actingAs($editor)->get("/training/{$training->id}/edit")->assertOk();
        $this->actingAs($editor)->delete("/training/{$training->id}")->assertSessionHas('error');
        $this->assertModelExists($training);
    }

    public function test_each_master_data_page_follows_its_own_permissions(): void
    {
        $viewer = $this->userWith(['ViewAny:Area']);

        // Boleh melihat Area, tanpa tombol tambah/edit/hapus, dan tidak bisa menyimpan.
        $this->actingAs($viewer)->get('/area')->assertOk()
            ->assertSee('TEST AREA')
            ->assertDontSee('data-record-add', false)
            ->assertDontSee('data-record-edit', false)
            ->assertDontSee('data-record-form', false);
        $this->actingAs($viewer)->post('/area', ['name' => 'AREA GELAP'])->assertSessionHas('error');
        $this->assertDatabaseMissing('areas', ['name' => 'AREA GELAP']);

        // Master lain tetap tertutup, dan menunya tidak muncul.
        foreach (['/divisi', '/position', '/jabatan', '/dokumentype'] as $url) {
            $this->actingAs($viewer)->get($url)->assertSessionHas('error');
        }
        $this->actingAs($viewer);
        $sidebar = view('layout.sidebarnav')->render();
        $this->assertStringContainsString('href="/area"', $sidebar);
        $this->assertStringNotContainsString('href="/divisi"', $sidebar);
        $this->assertStringNotContainsString('href="/jabatan"', $sidebar);

        $editor = $this->userWith(['ViewAny:Area', 'Create:Area', 'Update:Area']);
        $this->actingAs($editor)->get('/area')->assertOk()->assertSee('data-record-add', false)->assertSee('data-record-edit', false)->assertDontSee('>Hapus</button>', false);
        $this->actingAs($editor)->post('/area', ['name' => 'Area Baru'])->assertSessionHas('success');
        $this->assertDatabaseHas('areas', ['name' => 'AREA BARU']);
    }

    public function test_user_creation_assigns_jabatan_and_roles(): void
    {
        $username = 'testuser_'.rand(1000, 9999);
        $payload = [
            'username' => $username,
            'nama_lengkap' => 'Testing Role User',
            'employee_id' => 'EMP-'.rand(100, 999),
            'password' => 'secret123',
            'area_id' => 1,
            'divisi_id' => 1,
            'jabatan_id' => Jabatan::named('STAFF')->id,
            'roles' => [$this->roleId(Role::USER), $this->roleId(Role::TRAINER), $this->roleId(Role::OD_LEADER)],
            'roles_submitted' => '1',
            'email' => $username.'@example.com',
            'no_hp' => '081234567890',
        ];

        $this->actingAs($this->admin())->post('/user', $payload)->assertRedirect('user')->assertSessionHas('success');

        $createdUser = User::where('username', $username)->first();
        $this->assertNotNull($createdUser);
        $this->assertSame('TESTING ROLE USER', $createdUser->nama_lengkap);
        $this->assertSame('081234567890', $createdUser->no_hp);
        $this->assertSame('STAFF', $createdUser->jabatan->name);
        $this->assertEqualsCanonicalizing([Role::USER, Role::TRAINER, Role::OD_LEADER], $createdUser->roles->pluck('name')->all());
        $this->assertFalse($createdUser->isAdmin());
        $this->assertTrue($createdUser->can('Update:Training'));
        $this->assertTrue($createdUser->can('Manage:OdReport'));
        // Semuanya lewat peran; tidak ada hak akses yang menempel langsung ke orangnya.
        $this->assertCount(0, $createdUser->getDirectPermissions());
    }

    public function test_user_update_changes_jabatan_and_roles_independently(): void
    {
        $user = User::factory()->staff()->trainer()->create(['area_id' => 1, 'divisi_id' => 1]);
        $payload = [
            'username' => $user->username,
            'nama_lengkap' => $user->nama_lengkap,
            'area_id' => $user->area_id,
            'divisi_id' => $user->divisi_id,
        ];

        // Ganti jabatan saja: peran tidak berubah.
        $this->actingAs($this->admin())->put('/user/'.$user->id, [...$payload, 'jabatan_id' => Jabatan::named('COORDINATOR')->id])
            ->assertRedirect('user')->assertSessionHas('success');
        $user = $user->fresh();
        $this->assertSame('COORDINATOR', $user->jabatan->name);
        $this->assertEqualsCanonicalizing([Role::USER, Role::TRAINER], $user->roles->pluck('name')->all());

        // Ganti peran saja: jabatan tidak berubah.
        $this->actingAs($this->admin())->put('/user/'.$user->id, [...$payload, 'jabatan_id' => $user->jabatan_id, 'roles' => [$this->roleId(Role::USER)]])
            ->assertRedirect('user');
        $user = $user->fresh();
        $this->assertSame('COORDINATOR', $user->jabatan->name);
        $this->assertSame([Role::USER], $user->roles->pluck('name')->all());
        $this->assertFalse($user->can('ViewAny:Training'));
    }

    public function test_user_form_offers_jabatan_and_roles_as_separate_fields(): void
    {
        $this->actingAs($this->admin())->get('/user/create')->assertOk()
            ->assertSee('name="jabatan_id"', false)
            ->assertSee('name="roles[]"', false)
            ->assertSee('data-role="'.Role::TRAINER.'"', false)
            ->assertSee('data-role="'.Role::SUPER_ADMIN.'"', false)
            ->assertSee('Peran Akses')
            ->assertDontSee('name="trainer"', false)
            ->assertDontSee('name="od_access"', false);
    }

    public function test_sidebar_menus_are_hidden_when_user_lacks_permissions()
    {
        // 1. Staff user should not see Settings or Manage Trainings in sidebar
        $staffUser = User::factory()->staff()->create();

        $this->actingAs($staffUser);
        $sidebarStaff = view('layout.sidebarnav')->render();

        // Visible for Staff
        $this->assertStringContainsString('/dashboard', $sidebarStaff);
        $this->assertStringContainsString('/video', $sidebarStaff);
        $this->assertStringContainsString('/my-trainings', $sidebarStaff);
        $this->assertStringContainsString('/document', $sidebarStaff);

        // Hidden for Staff in sidebar
        $this->assertStringNotContainsString('/absent', $sidebarStaff);
        $this->assertStringNotContainsString('/training/create', $sidebarStaff);
        $this->assertStringNotContainsString('href="/training"', $sidebarStaff);
        $this->assertStringNotContainsString('/quiz', $sidebarStaff);
        $this->assertStringNotContainsString('/roles', $sidebarStaff);
        $this->assertStringNotContainsString('/user', $sidebarStaff);
        $this->assertStringNotContainsString('/area', $sidebarStaff);
        $this->assertStringNotContainsString('/divisi', $sidebarStaff);
        $this->assertStringNotContainsString('/position', $sidebarStaff);
        $this->assertStringNotContainsString('/dokumentype', $sidebarStaff);
        $this->assertStringNotContainsString('Settings', $sidebarStaff);

        // 2. Super admin should see all menus
        $this->actingAs($this->admin());
        $sidebarAdmin = view('layout.sidebarnav')->render();

        $this->assertStringContainsString('/dashboard', $sidebarAdmin);
        $this->assertStringContainsString('/video', $sidebarAdmin);
        $this->assertStringContainsString('href="/training"', $sidebarAdmin);
        // Pelatihan baru ditambahkan dari halaman Jadwal Pelatihan, seperti modul.
        $this->assertStringNotContainsString('/training/create', $sidebarAdmin);
        $this->assertStringContainsString('/my-trainings', $sidebarAdmin);
        $this->assertStringContainsString('/user', $sidebarAdmin);
        $this->assertStringContainsString('/roles', $sidebarAdmin);
        $this->assertStringContainsString('Peran & Hak Akses', $sidebarAdmin);
        $this->assertStringContainsString('/jabatan', $sidebarAdmin);
        $this->assertStringContainsString('/area', $sidebarAdmin);
        $this->assertStringContainsString('/divisi', $sidebarAdmin);
        $this->assertStringContainsString('/position', $sidebarAdmin);
        $this->assertStringContainsString('/dokumentype', $sidebarAdmin);
        $this->assertStringContainsString('Pengaturan', $sidebarAdmin);
        $this->assertStringNotContainsString('/subdivisi', $sidebarAdmin);
        $this->assertStringNotContainsString('/joblevel', $sidebarAdmin);
    }

    public function test_video_manage_buttons_only_shown_to_users_who_can_manage_videos()
    {
        $video = Video::create([
            'title' => 'Video Uji Tombol',
            'video_type' => 'link',
            'video_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);
        $editUrl = route('video.edit', $video->id);

        $this->actingAs(User::factory()->staff()->create())
            ->get('/video')
            ->assertOk()
            ->assertSee('Video Uji Tombol')
            ->assertDontSee($editUrl);

        $this->actingAs($this->admin())
            ->get('/video')
            ->assertOk()
            ->assertSee($editUrl);
    }

    public function test_appshell_brand_links_and_public_nav_are_rendered_accurately()
    {
        $this->get('/video')
            ->assertOk()
            ->assertSee('Galeri Video')
            ->assertSee('Permintaan Dokumen')
            ->assertSee('class="nav-link is-active"', false);

        $noDashboardRole = Role::create(['name' => 'Peserta Khusus', 'guard_name' => 'web']);
        $noDashboardRole->syncPermissions(['View:MyTrainings']);
        $limitedUser = User::factory()->staff()->roles('Peserta Khusus')->create();

        $this->actingAs($limitedUser)
            ->get(route('training.my-trainings'))
            ->assertOk()
            ->assertSee('href="'.route('training.my-trainings').'" class="topbar-brand"', false)
            ->assertSee('href="'.route('training.my-trainings').'" class="brand-link"', false)
            ->assertDontSee('href="'.route('dashboard').'" class="brand-link"', false);

        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('dashboard').'" class="brand-link"', false)
            ->assertSee('href="'.route('od-report.settings.index').'"', false)
            ->assertSee('class="sidebar-close', false);
    }
}
