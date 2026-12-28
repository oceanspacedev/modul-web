<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use App\Models\Video;
use Tests\TestCase;

/**
 * Master Aplikasi (/application): aplikasi yang memakai video dari sini. Kodenya menjadi penghubung, jadi tetap.
 */
class ApplicationTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'admin')->sole();
    }

    public function test_an_application_added_by_an_admin_can_be_ticked_and_has_a_page_at_once(): void
    {
        $this->actingAs($this->admin)->post('/application', ['name' => ' Kasir Toko ', 'url' => 'kasir.contoh.test'])
            ->assertRedirect('/application')->assertSessionHas('success');

        $application = Application::where('name', 'Kasir Toko')->sole();
        $this->assertSame(['kasir-toko', 'https://kasir.contoh.test', true], [$application->code, $application->url, $application->is_active]);

        $this->actingAs($this->admin)->get(route('video.create'))->assertOk()->assertSee('Kasir Toko');
        $this->get('/video?app=kasir-toko')->assertOk()->assertSee('Video Panduan Kasir Toko');
        $this->actingAs($this->admin)->get('/application')->assertOk()
            ->assertSee('Kasir Toko')->assertSee('kasir.contoh.test')->assertSee(route('video.index', ['app' => 'kasir-toko']));
    }

    public function test_the_code_never_changes_while_the_name_domain_and_status_can(): void
    {
        $application = Application::where('code', 'dnd')->sole();

        $this->actingAs($this->admin)->put("/application/{$application->id}", [
            'name' => 'DnD HR', 'code' => 'lain', 'url' => 'https://hr.contoh.test', 'is_active' => '0',
        ])->assertRedirect('/application')->assertSessionHas('success');

        $application->refresh();
        $this->assertSame(['dnd', 'DnD HR', 'https://hr.contoh.test', false], [$application->code, $application->name, $application->url, $application->is_active]);
    }

    public function test_a_wrong_or_taken_value_reopens_the_panel_with_its_error(): void
    {
        $wrong = ['name' => 'Lain', 'code' => 'DnD', 'url' => 'javascript://alert(1)'];
        $this->actingAs($this->admin)->from('/application')->post('/application', $wrong)->assertRedirect('/application');
        $this->actingAs($this->admin)->get('/application')->assertOk()->assertSee('data-show-on-load', false)->assertSee('value="Lain"', false);

        $this->actingAs($this->admin)->from('/application')->post('/application', $wrong)->assertSessionHasErrors(['code', 'url']);
        $this->actingAs($this->admin)->from('/application')->post('/application', ['name' => 'DnD', 'code' => 'dnd-2'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->from('/application')->post('/application', ['name' => '!!!'])->assertSessionHasErrors('code');
    }

    public function test_an_application_with_videos_cannot_be_deleted(): void
    {
        $application = Application::where('code', 'gais')->sole();
        $video = Video::create(['title' => 'Pinjam Mobil', 'video_type' => 'link', 'video_link' => 'https://youtu.be/dQw4w9WgXcQ']);
        $video->applications()->attach($application);

        $this->actingAs($this->admin)->delete("/application/{$application->id}")->assertSessionHas('error');
        $this->assertModelExists($application);

        $video->delete();
        $this->actingAs($this->admin)->delete("/application/{$application->id}")->assertSessionHas('success');
        $this->assertModelMissing($application);
    }

    public function test_the_list_is_searched_filtered_and_sorted_by_the_server(): void
    {
        $video = Video::create(['title' => 'Buat Plan', 'video_type' => 'file', 'video_file' => 'videos/plan.mp4']);
        $video->applications()->attach(Application::where('code', 'sam-app')->sole());
        Application::where('code', 'ontime')->sole()->update(['is_active' => false]);
        $names = fn (array $query) => $this->actingAs($this->admin)->get(route('application.index', $query))->assertOk()
            ->viewData('applications')->pluck('name')->all();

        $this->assertSame(['SAM App', 'SAM Web'], $names(['search' => 'sam-']));
        $this->assertSame(['Ontime'], $names(['status' => 'nonaktif']));
        $this->assertSame(['SAM App'], $names(['video' => 'ada']));
        $this->assertSame('SAM App', $names(['sort' => 'video', 'arah' => 'desc'])[0]);
        $this->assertSame('WMS Web', $names(['sort' => 'kode', 'arah' => 'desc'])[0]);
    }

    public function test_applications_need_their_own_permission(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->from('/dashboard')->get('/application')->assertRedirect('/dashboard')->assertSessionHas('error');
        $this->actingAs($staff)->post('/application', ['name' => 'Rahasia']);
        $this->assertDatabaseMissing('applications', ['name' => 'Rahasia']);
    }
}
