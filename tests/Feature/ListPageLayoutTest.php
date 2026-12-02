<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Halaman daftar memakai kerangka yang sama: kotak cari di kanan toolbar, "Total N ..." dan nomor halaman di bawah
// tabel, serta kolom No rata tengah.
class ListPageLayoutTest extends TestCase
{
    public static function listPages(): array
    {
        return [
            'area' => ['/area', 'Total 1 area'],
            'divisi' => ['/divisi', 'Total 1 divisi'],
            'posisi' => ['/position', 'Total 0 posisi'],
            'tipe dokumen' => ['/dokumentype', 'Total 1 tipe dokumen'],
            'user' => ['/user', 'Total 1 user'],
            'pelatihan' => ['/training', 'Total 0 pelatihan'],
            'modul belajar' => ['/learning-module', 'Total 0 modul'],
            'dokumen' => ['/document', 'Total 0 dokumen'],
            'kategori dokumen' => ['/kategori-dokumen', 'kategori'],
            'jabatan' => ['/roles', 'pengguna'],
        ];
    }

    #[DataProvider('listPages')]
    public function test_list_page_shows_the_total_under_the_table(string $url, string $total): void
    {
        $this->actingAs(User::where('username', 'admin')->first())->get($url)
            ->assertOk()
            ->assertSee($total)
            ->assertDontSee('Menampilkan')
            ->assertDontSee('Daftar Modul');
    }

    public function test_search_box_sits_on_the_right_of_the_toolbar(): void
    {
        $admin = User::where('username', 'admin')->first();

        foreach (['/area', '/divisi', '/position', '/dokumentype', '/kategori-dokumen', '/learning-module', '/training'] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<form[^>]*class="ml-auto m-0" role="search"/', $html, "Kotak cari di {$url} harus di kanan toolbar.");
        }
    }

    public function test_no_column_is_centered_on_every_list(): void
    {
        $admin = User::where('username', 'admin')->first();

        foreach (['/area', '/divisi', '/position', '/dokumentype', '/training', '/learning-module', '/document'] as $url) {
            $this->actingAs($admin)->get($url)->assertSee('<th style="width: 60px;" class="text-center">No</th>', false);
        }
    }

    public function test_footer_component_handles_plain_collections_and_keeps_filters_in_page_links(): void
    {
        $plain = Blade::render('<x-list-footer :items="$items" noun="kategori" />', ['items' => collect([1, 2, 3])]);
        $this->assertStringContainsString('Total 3 kategori', $plain);
        $this->assertStringNotContainsString('pagination', $plain);

        $this->get('/area?search=PT&page=1');
        $paginator = (new LengthAwarePaginator(range(1, 10), 25, 10, 1, ['path' => url('/area')]))->appends([]);
        request()->query->set('search', 'PT');
        $paged = Blade::render('<x-list-footer :items="$items" noun="area" />', ['items' => $paginator]);

        $this->assertStringContainsString('Total 25 area', $paged);
        $this->assertStringContainsString('search=PT', $paged);
    }
}
