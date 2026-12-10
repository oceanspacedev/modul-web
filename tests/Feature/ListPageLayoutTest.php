<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Halaman daftar memakai kerangka yang sama: "Total N ..." dan nomor halaman di bawah tabel. Daftar sederhana punya
// kotak cari di kanan toolbar dan kolom No rata tengah; daftar yang datanya banyak memakai x-data-table.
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

        foreach (['/area', '/position', '/dokumentype'] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<form[^>]*class="ml-auto m-0" role="search"/', $html, "Kotak cari di {$url} harus di kanan toolbar.");
        }
    }

    public function test_plain_lists_number_their_rows_in_a_centered_column(): void
    {
        $admin = User::where('username', 'admin')->first();

        foreach (['/area', '/position', '/dokumentype'] as $url) {
            $this->actingAs($admin)->get($url)->assertSee('<th style="width: 60px;" class="text-center">No</th>', false);
        }
    }

    // Daftar yang datanya banyak memakai x-data-table: kotak cari di kiri toolbar, tombol Filter/Urutkan/Kolom di
    // kanan, tanpa kolom No, dan pilihan jumlah baris di bawah tabel.
    public function test_large_lists_share_the_data_table_layout(): void
    {
        $admin = User::where('username', 'admin')->first();

        foreach (['/user', '/divisi', '/training', '/learning-module', '/document', '/od-report/permintaan', '/od-report/dokumen', '/dokumen-builder', '/kategori-dokumen'] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<form[^>]*class="data-table-search m-0" role="search"/', $html, "Kotak cari di {$url} harus memakai toolbar x-data-table.");
            $this->assertMatchesRegularExpression('/data-dt-panel="filter".*data-dt-panel="sort".*data-dt-panel="columns"/s', $html, "Toolbar {$url} harus punya Filter, Urutkan, dan Kolom.");
            $this->assertStringContainsString('Baris per halaman', $html, "Daftar {$url} harus bisa memilih jumlah baris.");
            $this->assertStringNotContainsString('>No</th>', $html, "Daftar {$url} tidak memakai kolom No.");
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
