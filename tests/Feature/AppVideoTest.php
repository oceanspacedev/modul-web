<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Training;
use App\Models\User;
use App\Models\Video;
use App\Support\StorageUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Video panduan per aplikasi: dibaca menu Bantuan di aplikasi HP lewat API, dan dibuka aplikasi web lewat /video?app=...
 */
class AppVideoTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = User::where('username', 'admin')->sole();
    }

    /** @param list<string> $apps kode aplikasi yang menampilkannya */
    private function video(array $attributes = [], array $apps = ['sam-app']): Video
    {
        $video = Video::create([
            'title' => 'Buat Plan',
            'video_type' => 'file',
            'video_file' => 'videos/plan.mp4',
            ...$attributes,
        ]);
        $video->applications()->sync($this->ids(...$apps));

        return $video;
    }

    /** @return list<int> */
    private function ids(string ...$codes): array
    {
        return Application::whereIn('code', $codes)->pluck('id')->all();
    }

    /** @return list<string> */
    private function titlesFor(string $app): array
    {
        return $this->getJson('/api/videos?app='.$app)->assertOk()->json('data.*.title');
    }

    public function test_an_app_reads_its_own_videos_without_signing_in_in_upload_order(): void
    {
        $this->video(['title' => 'Lama', 'thumbnail' => 'videos/thumbnails/plan.jpg']);
        $this->video(['title' => 'Baru']);
        $this->video(['title' => 'Gudang'], ['wms-app']);
        $this->video(['title' => 'Web saja'], ['sam-web']);
        $this->video(['title' => 'Materi pelatihan'], []);

        $this->assertSame(['Lama', 'Baru'], $this->titlesFor('sam-app'));
        $this->assertSame(['Gudang'], $this->titlesFor('wms-app'));
        $this->assertSame(['Web saja'], $this->titlesFor('sam-web'));

        $this->getJson('/api/videos?app=sam-app')->assertExactJsonStructure([
            'data' => ['*' => ['id', 'title', 'cover_url', 'video_url']],
        ])->assertJsonPath('data.0.cover_url', StorageUrl::for('videos/thumbnails/plan.jpg'))
            ->assertJsonPath('data.0.video_url', StorageUrl::for('videos/plan.mp4'))
            ->assertJsonPath('data.1.cover_url', null);
    }

    public function test_an_unknown_or_inactive_app_has_no_videos_and_no_page(): void
    {
        $video = $this->video();
        $this->getJson('/api/videos')->assertUnprocessable();
        $this->assertSame([], $this->titlesFor('lain'));
        $this->get('/video?app=lain')->assertNotFound();
        $this->get(route('video.show', ['video' => $video, 'app' => 'lain']))->assertNotFound();

        Application::where('code', 'sam-app')->sole()->update(['is_active' => false]);
        $this->assertSame([], $this->titlesFor('sam-app'));
        $this->get('/video?app=sam-app')->assertNotFound();
        $this->get('/video')->assertOk()->assertSee('Buat Plan')->assertDontSee('SAM App');
    }

    public function test_an_app_has_its_own_page_that_a_guest_can_search_and_watch_within(): void
    {
        $dnd = $this->video(['title' => 'Ajukan Cuti'], ['dnd', 'gais']);
        $this->video(['title' => 'Absen Masuk', 'video_type' => 'link', 'video_file' => null, 'video_link' => 'https://youtu.be/dQw4w9WgXcQ'], ['dnd']);
        $this->video(['title' => 'Pinjam Mobil'], ['gais']);
        Application::where('code', 'dnd')->sole()->update(['url' => 'https://dnd.contoh.test']);

        $this->get('/video?app=dnd')->assertOk()->assertSee('Video Panduan DnD')
            ->assertSee('Ajukan Cuti')->assertSee('Absen Masuk')->assertDontSee('Pinjam Mobil')
            ->assertSee(route('video.show', ['video' => $dnd, 'app' => 'dnd']))
            ->assertSee('href="https://dnd.contoh.test"', false)->assertDontSee('<select name="app"', false);
        $this->get('/video?app=dnd&search=cuti')->assertOk()->assertSee('Ajukan Cuti')->assertDontSee('Absen Masuk')
            ->assertSee('<input type="hidden" name="app" value="dnd">', false);
        $this->get('/video?app=ontime')->assertOk()->assertSee('Belum ada video panduan untuk Ontime');

        $this->get(route('video.show', ['video' => $dnd, 'app' => 'dnd']))->assertOk()
            ->assertSee('Absen Masuk')->assertDontSee('Pinjam Mobil')
            ->assertSee(route('video.index', ['app' => 'dnd']));
        $this->get('/video?app=')->assertOk()->assertSee('Galeri Video Materi')->assertSee('Pinjam Mobil')
            ->assertSee('<option value="gais" >GAIS</option>', false)->assertDontSee('<option value="ontime"', false);
    }

    public function test_a_link_and_a_video_with_an_active_quiz_stay_out_of_the_app(): void
    {
        $this->video(['title' => 'Link', 'video_type' => 'link', 'video_file' => null, 'video_link' => 'https://youtu.be/dQw4w9WgXcQ']);
        $quiz = $this->video(['title' => 'Kuis'])->quizModule()->create([
            'title' => 'Kuis', 'has_pretest' => true, 'has_posttest' => false, 'is_published' => true,
        ]);
        $this->assertSame([], $this->titlesFor('sam-app'));

        $quiz->update(['is_published' => false]);
        $this->assertSame(['Kuis'], $this->titlesFor('sam-app'));
    }

    public function test_an_admin_sets_the_order_of_each_app_and_a_new_video_comes_last(): void
    {
        [$a, $b, $c] = array_map(fn (string $title) => $this->video(['title' => $title], ['sam-app', 'sam-web']), ['A', 'B', 'C']);
        $other = $this->video(['title' => 'Lain'], ['dnd']);
        $app = Application::where('code', 'sam-app')->sole();
        $order = fn (array $videos) => $this->actingAs($this->admin)
            ->put(route('video.reorder', $app), ['videos' => array_map(fn (Video $video) => $video->id, $videos)]);

        $order([$c, $a, $b, $other])->assertRedirect($app->guideUrl())->assertSessionHas('success');
        $this->assertSame(['C', 'A', 'B'], $this->titlesFor('sam-app'));
        $this->assertSame(['A', 'B', 'C'], $this->titlesFor('sam-web'));
        $this->get('/video?app=sam-app')->assertOk()->assertSee('Atur Urutan')->assertSeeInOrder(['>C<', '>A<', '>B<'], false);

        // Menyimpan ulang formnya tidak mengubah urutan, dan video baru masuk paling akhir.
        $this->put(route('video.update', $c), ['title' => 'C2', 'video_type' => 'file', 'application_ids' => $this->ids('sam-app', 'sam-web')])->assertSessionHasNoErrors();
        $this->video(['title' => 'D']);
        $this->assertSame(['C2', 'A', 'B', 'D'], $this->titlesFor('sam-app'));

        // Halaman tonton melanjutkan ke video berikutnya, lalu kembali ke awal.
        $next = $this->get(route('video.show', ['video' => $b, 'app' => 'sam-app']))->assertOk()->viewData('otherVideos');
        $this->assertSame(['D', 'C2', 'A'], $next->pluck('title')->all());

        $order([])->assertSessionHasErrors('videos');
        auth()->logout();
        $this->get('/video?app=sam-app')->assertOk()->assertDontSee('Atur Urutan');
        $this->put(route('video.reorder', $app), ['videos' => [$a->id]])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->staff()->create())->put(route('video.reorder', $app), ['videos' => [$a->id]]);
        $this->assertSame(['C2', 'A', 'B', 'D'], $this->titlesFor('sam-app'));
    }

    public function test_an_admin_ticks_the_apps_on_the_video_form(): void
    {
        $this->actingAs($this->admin)->get(route('video.create'))->assertOk()->assertSee('Tampilkan di aplikasi');

        $this->actingAs($this->admin)->post(route('video.store'), [
            'title' => 'Buat Plan',
            'video_type' => 'file',
            'video_file' => UploadedFile::fake()->create('plan.mp4', 100, 'video/mp4'),
            'application_ids' => $this->ids('sam-app', 'sam-web'),
        ])->assertSessionHasNoErrors();

        $video = Video::sole();
        $this->assertSame(['Buat Plan'], $this->titlesFor('sam-app'));
        $this->assertSame(['Buat Plan'], $this->titlesFor('sam-web'));
        $this->assertSame([], $this->titlesFor('wms-app'));
        $this->actingAs($this->admin)->get(route('video.edit', $video))->assertOk()
            ->assertSee('id="application-sam-app" name="application_ids[]" value="'.$this->ids('sam-app')[0].'" checked', false)
            ->assertSee('id="application-sam-web" name="application_ids[]" value="'.$this->ids('sam-web')[0].'" checked', false)
            ->assertDontSee('id="application-wms-app" name="application_ids[]" value="'.$this->ids('wms-app')[0].'" checked', false);
        $this->actingAs($this->admin)->get(route('video.index'))->assertOk()->assertSee('SAM App, SAM Web');

        $this->actingAs($this->admin)->put(route('video.update', $video), [
            'title' => 'Buat Plan', 'video_type' => 'file',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $this->titlesFor('sam-app'));

        $this->actingAs($this->admin)->put(route('video.update', $video), [
            'title' => 'Buat Plan', 'video_type' => 'file', 'application_ids' => [...$this->ids('sam-app'), 999],
        ])->assertSessionHasErrors('application_ids.1');
    }

    public function test_an_inactive_app_stays_on_its_video_when_the_form_is_saved_but_is_not_offered_to_others(): void
    {
        $video = $this->video();
        Application::where('code', 'sam-app')->sole()->update(['is_active' => false]);

        $this->actingAs($this->admin)->get(route('video.create'))->assertOk()->assertDontSee('id="application-sam-app"', false);
        $this->actingAs($this->admin)->get(route('video.edit', $video))->assertOk()
            ->assertSee('id="application-sam-app" name="application_ids[]" value="'.$this->ids('sam-app')[0].'" checked', false)
            ->assertSee('(nonaktif)');
    }

    public function test_replacing_the_file_of_a_training_video_keeps_the_apps(): void
    {
        $training = Training::create([
            'title' => 'K3', 'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(), 'start_time' => '08:00', 'end_time' => '10:00',
        ]);
        $video = $this->video(['training_id' => $training->id]);

        $this->actingAs($this->admin)->post(route('video.store'), [
            'title' => 'Baru', 'video_type' => 'file', 'training_id' => $training->id,
            'video_file' => UploadedFile::fake()->create('baru.mp4', 100, 'video/mp4'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['sam-app'], $video->applications()->pluck('code')->all());
    }
}
