<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Halaman Panduan Penggunaan: setiap bagian punya video (dan poster) yang benar-benar ada, langkah video bisa diklik,
 * dan teksnya hanya catatan penting.
 */
class GuidePageTest extends TestCase
{
    private function manifest(): array
    {
        return json_decode(file_get_contents(public_path('assets/panduan/video/manifest.json')), true);
    }

    public function test_every_guide_video_and_poster_exists(): void
    {
        $html = $this->actingAs(User::factory()->staff()->create())->get('/panduan')->assertOk()->getContent();

        preg_match_all('#(?:src|poster)="[^"]*(/assets/panduan/video/[^"?]+)#', $html, $matches);

        $this->assertNotEmpty($matches[1]);
        foreach (array_unique($matches[1]) as $src) {
            $this->assertFileExists(public_path(ltrim($src, '/')), "File panduan {$src} tidak ada di folder public.");
        }
    }

    public function test_each_recorded_video_has_a_section_with_clickable_steps(): void
    {
        $response = $this->actingAs(User::factory()->staff()->create())->get('/panduan')->assertOk();

        foreach ($this->manifest() as $id => $video) {
            $response->assertSee('id="'.$id.'"', false)
                ->assertSee($id.'.webm', false)
                ->assertSee($video['chapters'][0]['label']);
            $this->assertNotEmpty($video['chapters'], "Video {$id} belum punya langkah.");
            $this->assertGreaterThan(0, $video['duration']);
        }

        $response->assertSee('data-seek="0"', false);
    }

    public function test_guide_covers_every_role_and_the_important_notes(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/panduan')
            ->assertOk()
            ->assertSeeInOrder(['Admin &amp; pemateri', 'Peserta', 'Tim OD'], false)
            ->assertSee('Masuk dan mengenal menu')
            ->assertSee('Portal peserta')
            ->assertSee('Dokumen Builder')
            ->assertSee('Daily Report')
            ->assertSee('kode 6 digit')
            ->assertSee('Trainer')
            ->assertSee('Masalah umum')
            ->assertSee('Hak akses bawaan');
    }
}
