<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\User;
use App\Models\Video;
use App\Support\StorageUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Video panduan yang dibaca aplikasi HP (SAM dan WMS) untuk menu Bantuan.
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

    private function video(array $attributes = []): Video
    {
        return Video::create([
            'title' => 'Buat Plan',
            'video_type' => 'file',
            'video_file' => 'videos/plan.mp4',
            'app' => 'sam',
            ...$attributes,
        ]);
    }

    /** @return list<string> */
    private function titlesFor(string $app): array
    {
        return $this->getJson('/api/videos?app='.$app)->assertOk()->json('data.*.title');
    }

    public function test_an_app_reads_its_own_videos_without_signing_in_newest_first(): void
    {
        $this->freezeTime();
        $this->video(['title' => 'Lama', 'thumbnail' => 'videos/thumbnails/plan.jpg']);
        $this->video(['title' => 'Baru']);
        $this->video(['title' => 'Gudang', 'app' => 'wms']);
        $this->video(['title' => 'Materi pelatihan', 'app' => null]);

        $this->assertSame(['Baru', 'Lama'], $this->titlesFor('sam'));
        $this->assertSame(['Gudang'], $this->titlesFor('wms'));

        $this->getJson('/api/videos?app=sam')->assertExactJsonStructure([
            'data' => ['*' => ['id', 'title', 'cover_url', 'video_url']],
        ])->assertJsonPath('data.1.cover_url', StorageUrl::for('videos/thumbnails/plan.jpg'))
            ->assertJsonPath('data.1.video_url', StorageUrl::for('videos/plan.mp4'))
            ->assertJsonPath('data.0.cover_url', null);
    }

    public function test_an_unknown_app_is_refused(): void
    {
        $this->getJson('/api/videos')->assertUnprocessable();
        $this->getJson('/api/videos?app=lain')->assertUnprocessable();
    }

    public function test_a_link_and_a_video_with_an_active_quiz_stay_out_of_the_app(): void
    {
        $this->video(['title' => 'Link', 'video_type' => 'link', 'video_file' => null, 'video_link' => 'https://youtu.be/dQw4w9WgXcQ']);
        $quiz = $this->video(['title' => 'Kuis'])->quizModule()->create([
            'title' => 'Kuis', 'has_pretest' => true, 'has_posttest' => false, 'is_published' => true,
        ]);
        $this->assertSame([], $this->titlesFor('sam'));

        $quiz->update(['is_published' => false]);
        $this->assertSame(['Kuis'], $this->titlesFor('sam'));
    }

    public function test_an_admin_chooses_the_app_on_the_video_form(): void
    {
        $this->actingAs($this->admin)->get(route('video.create'))->assertOk()->assertSee('Tampilkan di aplikasi');

        $this->actingAs($this->admin)->post(route('video.store'), [
            'title' => 'Buat Plan',
            'video_type' => 'file',
            'video_file' => UploadedFile::fake()->create('plan.mp4', 100, 'video/mp4'),
            'app' => 'sam',
        ])->assertSessionHasNoErrors();

        $video = Video::sole();
        $this->assertSame(['Buat Plan'], $this->titlesFor('sam'));
        $this->actingAs($this->admin)->get(route('video.edit', $video))->assertOk()
            ->assertSee('<option value="sam" selected>SAM</option>', false);
        $this->actingAs($this->admin)->get(route('video.index'))->assertOk()->assertSee('Aplikasi SAM');

        $this->actingAs($this->admin)->put(route('video.update', $video), [
            'title' => 'Buat Plan', 'video_type' => 'file', 'app' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $this->titlesFor('sam'));

        $this->actingAs($this->admin)->put(route('video.update', $video), [
            'title' => 'Buat Plan', 'video_type' => 'file', 'app' => 'lain',
        ])->assertSessionHasErrors('app');
    }

    public function test_replacing_the_file_of_a_training_video_keeps_the_app(): void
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

        $this->assertSame('sam', $video->refresh()->app);
    }
}
