<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserGuide;
use Tests\TestCase;

/**
 * Panduan Penggunaan disusun per menu: tiap menu bisa dicari, punya kotak di atas dan kartu berisi video (file,
 * poster, langkah yang bisa diklik), serta satu tips singkat.
 */
class GuidePageTest extends TestCase
{
    public function test_every_menu_has_a_tile_and_a_card_with_its_videos(): void
    {
        $menus = UserGuide::menus();
        $this->assertNotEmpty($menus, 'Belum ada video panduan di manifest.');

        $response = $this->actingAs(User::factory()->staff()->create())->get('/panduan')
            ->assertOk()
            ->assertSee('data-guide-search', false)
            ->assertSee('Masalah umum')
            // Panduan Masuk tampil lebih dulu; menu lain dipilih dari daftar di kotak cari.
            ->assertSee('class="card guide-menu " id="menu-masuk"', false);
        $html = $response->getContent();

        foreach ($menus as $menu) {
            $response->assertSee('data-guide-option data-target="menu-'.$menu['id'].'"', false)
                ->assertSee($menu['label'])
                ->assertSee($menu['tip'], false);
            if ($menu['id'] !== 'masuk') {
                $response->assertSee('class="card guide-menu d-none" id="menu-'.$menu['id'].'"', false);
            }
            $this->assertMatchesRegularExpression('/data-search="[^"]*'.preg_quote(e(mb_strtolower($menu['label'])), '/').'/', $html, "Menu {$menu['label']} tidak bisa dicari.");

            foreach ($menu['videos'] as $video) {
                $response->assertSee($video['chapters'][0]['label'])
                    ->assertSee('data-seek="'.$video['chapters'][0]['t'].'"', false);
                foreach (['webm', 'jpg'] as $extension) {
                    $this->assertFileExists(public_path(UserGuide::VIDEO_DIR.'/'.$video['id'].'.'.$extension), "File {$video['id']}.{$extension} tidak ada.");
                    $this->assertStringContainsString($video['id'].'.'.$extension, $html);
                }
                $this->assertGreaterThan(0, $video['duration']);
            }
        }
    }

    public function test_menu_names_match_the_sidebar(): void
    {
        $sidebar = file_get_contents(resource_path('views/layout/sidebarnav.blade.php'));

        foreach (UserGuide::menus() as $menu) {
            if (in_array($menu['id'], ['masuk', 'pengaturan-od'], true)) {
                continue; // Bukan menu (masuk) atau tertulis "Pengaturan" saja di bawah Report.
            }
            $this->assertStringContainsString($menu['label'], $sidebar, "Menu {$menu['label']} tidak ada di menu samping.");
            $this->assertStringContainsString(explode(' ', $menu['icon'])[1], $sidebar, "Ikon {$menu['label']} beda dengan menu samping.");
        }
    }

    public function test_guide_text_stays_short(): void
    {
        foreach (UserGuide::menus() as $menu) {
            $this->assertLessThanOrEqual(110, mb_strlen(strip_tags($menu['tip'])), "Tips {$menu['label']} terlalu panjang.");
        }

        $this->assertLessThanOrEqual(6, count(UserGuide::faq()));
    }

    public function test_old_detail_pages_are_gone(): void
    {
        $this->actingAs(User::factory()->staff()->create())->get('/panduan/sesi')->assertNotFound();
    }
}
