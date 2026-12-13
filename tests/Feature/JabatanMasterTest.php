<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

/**
 * Master Jabatan: jabatan karyawan (dari DnD) yang terpisah dari peran akses sistem.
 */
class JabatanMasterTest extends TestCase
{
    private function admin(): User
    {
        return User::where('username', 'admin')->first();
    }

    public function test_list_shows_built_in_jabatan_by_level_with_employee_counts(): void
    {
        User::factory()->jabatan('MANAGER')->count(2)->create();

        $response = $this->actingAs($this->admin())->get('/jabatan')->assertOk()
            ->assertSee('Jabatan tidak membawa hak akses')
            ->assertSee('data-table="jabatan"', false)
            ->assertSee('Tambah Jabatan')
            ->assertSee('Bawaan');

        // Level tertinggi dulu.
        $this->assertSame(['ADMIN', 'BOD', 'CHIEF', 'MANAGER', 'COORDINATOR', 'TEAM LEADER', 'STAFF'], $response->viewData('records')->pluck('name')->all());
        $this->assertSame(2, $response->viewData('records')->firstWhere('name', 'MANAGER')->users_count);
        $response->assertSee(route('user.index', ['jabatan_id' => Jabatan::named('MANAGER')->id]), false);

        $names = fn (array $query) => $this->actingAs($this->admin())->get(route('jabatan.index', $query))->viewData('records')->pluck('name')->all();
        $this->assertSame(['MANAGER'], $names(['search' => 'manag']));
        $this->assertSame(['ADMIN', 'MANAGER'], $names(['karyawan' => 'ada']));
    }

    public function test_jabatan_is_created_and_updated_without_touching_roles(): void
    {
        $rolesBefore = Role::count();

        $this->actingAs($this->admin())->post('/jabatan', ['name' => ' supervisor  gudang ', 'level' => '25', 'requires_approval' => '1'])
            ->assertRedirect('/jabatan')->assertSessionHas('success');

        $jabatan = Jabatan::where('name', 'SUPERVISOR GUDANG')->sole();
        $this->assertSame(25, $jabatan->level);
        $this->assertTrue($jabatan->requires_approval);
        $this->assertSame($rolesBefore, Role::count());

        $this->actingAs($this->admin())->put("/jabatan/{$jabatan->id}", ['name' => 'SUPERVISOR', 'level' => '', 'requires_approval' => '0'])
            ->assertRedirect('/jabatan')->assertSessionHas('success');
        $jabatan->refresh();
        $this->assertSame('SUPERVISOR', $jabatan->name);
        $this->assertNull($jabatan->level);
        $this->assertFalse($jabatan->requires_approval);

        // Nama unik tanpa membedakan huruf besar/kecil.
        $this->actingAs($this->admin())->post('/jabatan', ['name' => 'staff'])->assertSessionHasErrors('name');
    }

    public function test_built_in_jabatan_keeps_its_name_and_cannot_be_deleted(): void
    {
        $staff = Jabatan::named('STAFF');

        $this->actingAs($this->admin())->put("/jabatan/{$staff->id}", ['name' => 'KARYAWAN', 'level' => '10'])->assertSessionHas('error');
        $this->assertSame('STAFF', $staff->fresh()->name);

        // Level dan kewajiban approval jabatan bawaan tetap boleh diatur.
        $this->actingAs($this->admin())->put("/jabatan/{$staff->id}", ['name' => 'STAFF', 'level' => '12', 'requires_approval' => '1'])->assertSessionHas('success');
        $this->assertSame(12, $staff->fresh()->level);
        $this->assertTrue($staff->fresh()->requires_approval);

        $this->actingAs($this->admin())->from('/jabatan')->delete("/jabatan/{$staff->id}")->assertSessionHas('error');
        $this->assertModelExists($staff);
    }

    public function test_jabatan_in_use_cannot_be_deleted(): void
    {
        $unused = Jabatan::create(['name' => 'MAGANG']);
        $held = Jabatan::create(['name' => 'KONTRAK']);
        $targeted = Jabatan::create(['name' => 'SALES']);
        User::factory()->jabatan('KONTRAK')->create()->delete();
        Document::create(['name' => 'SOP Sales', 'divisi_id' => 1, 'jabatan_id' => $targeted->id, 'document_type' => 1, 'path' => 'sop-sales.pdf']);

        // Karyawan yang diarsipkan dan dokumen yang menyasar jabatan itu sama-sama menahan penghapusan.
        $this->actingAs($this->admin())->from('/jabatan')->delete("/jabatan/{$held->id}")->assertSessionHas('error');
        $this->actingAs($this->admin())->from('/jabatan')->delete("/jabatan/{$targeted->id}")->assertSessionHas('error');
        $this->assertModelExists($held);
        $this->assertModelExists($targeted);

        $this->actingAs($this->admin())->delete("/jabatan/{$unused->id}")->assertRedirect('/jabatan')->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_jabatan_page_needs_its_own_permission(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/jabatan')->assertSessionHas('error');
        $this->actingAs($staff)->post('/jabatan', ['name' => 'LIAR'])->assertSessionHas('error');
        $this->assertFalse(Jabatan::where('name', 'LIAR')->exists());

        $staff->givePermissionTo('ViewAny:Jabatan');
        $this->actingAs($staff->fresh())->get('/jabatan')->assertOk()->assertDontSee('data-record-add', false)->assertDontSee('data-record-edit', false);
    }
}
