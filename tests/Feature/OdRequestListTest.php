<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Tabel Permintaan Masuk: satu kolom satu data, kolom tambahan bisa ditampilkan dari tabel, diurutkan per kolom, dan
 * difilter per kolom.
 */
class OdRequestListTest extends TestCase
{
    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        Storage::fake();
        // Badan usaha di form harus salah satu area.
        Area::create(['name' => 'PT MEDIA SELULAR INDONESIA']);
        Area::create(['name' => 'CV TOP SELULAR']);

        $this->leader = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $this->leader->assignRole(Role::OD_LEADER);
        $this->leader = $this->leader->fresh();
    }

    /** Pengajuan lewat form publik dengan satu proses. */
    private function submit(string $name, string $priority = 'High', array $overrides = []): DocumentRequest
    {
        $this->post(route('document-request.store'), [
            'kategori' => DocumentCategory::where('code', 'IK')->value('id'),
            'nama' => $name,
            'divisi' => 'General Affair Aset',
            'departemen' => 'Warehouse',
            'jabatan' => 'Leader',
            'whatsapp' => '0812-3456-7890',
            'email' => 'pemohon@example.com',
            'badan_usaha' => 'PT MEDIA SELULAR INDONESIA',
            'proses' => [['judul' => 'Penerimaan barang', 'tujuan' => 'Supaya penerimaan barang seragam di semua gudang.', 'prioritas' => $priority]],
            'obs_tanggal_1' => '2026-11-20',
            'idempotency_key' => 'kunci-'.md5($name),
            ...$overrides,
        ])->assertRedirect();

        return DocumentRequest::latest('id')->firstOrFail();
    }

    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->leader)->get(route('od-report.requests.index', $query))->assertOk();
    }

    public function test_each_field_has_its_own_column_and_extra_columns_wait_to_be_shown(): void
    {
        $this->submit('BUDI PEMOHON');

        $html = $this->list()->getContent();

        // Departemen dan badan usaha punya kolom sendiri, tidak lagi digabung di bawah nama pemohon.
        $this->assertMatchesRegularExpression('/<td data-col="pemohon">\s*<span[^>]*>BUDI PEMOHON<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="departemen">\s*<span[^>]*>Warehouse<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="badan_usaha">\s*<span[^>]*>PT MEDIA SELULAR INDONESIA<\/span>/', $html);
        $this->assertStringNotContainsString('Warehouse · PT MEDIA SELULAR INDONESIA', $html);

        // Data yang dulu hanya ada di detail (mis. email, divisi) sudah ada di tabel, tersembunyi sampai dipilih.
        $this->assertMatchesRegularExpression('/<td data-col="email">\s*<a href="mailto:pemohon@example.com"/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="divisi">\s*<span[^>]*>General Affair Aset<\/span>/', $html);
        $this->assertStringContainsString('[data-table=permintaan-masuk] table [data-col=email]', $html);
        $this->assertStringNotContainsString('[data-table=permintaan-masuk] table [data-col=departemen]', $html);
        $this->assertStringContainsString('data-dt-action="toggle" data-dt-key="email"', $html);

        // Kolom utama (kode) selalu tampil: tidak bisa disembunyikan atau digeser.
        $this->assertStringNotContainsString('data-dt-key="kode"', $html);
    }

    public function test_rows_sort_by_any_column_and_old_sort_links_still_work(): void
    {
        $this->submit('CITRA LESTARI', 'Low');
        Carbon::setTestNow('2026-11-18 11:00:00');
        $this->submit('ANI WIJAYA', 'Urgent');
        Carbon::setTestNow('2026-11-18 12:00:00');
        $this->submit('BAYU SAPUTRA', 'Medium');

        $this->list()->assertSeeInOrder(['BAYU SAPUTRA', 'ANI WIJAYA', 'CITRA LESTARI']);
        $this->list(['sort' => 'pemohon', 'arah' => 'asc'])->assertSeeInOrder(['ANI WIJAYA', 'BAYU SAPUTRA', 'CITRA LESTARI']);
        $this->list(['sort' => 'pemohon', 'arah' => 'desc'])->assertSeeInOrder(['CITRA LESTARI', 'BAYU SAPUTRA', 'ANI WIJAYA']);
        $this->list(['sort' => 'tanggal', 'arah' => 'asc'])->assertSeeInOrder(['CITRA LESTARI', 'ANI WIJAYA', 'BAYU SAPUTRA']);
        $this->list(['sort' => 'prioritas', 'arah' => 'desc'])->assertSeeInOrder(['CITRA LESTARI', 'BAYU SAPUTRA', 'ANI WIJAYA']);

        // Tautan dari dropdown Urutkan versi lama.
        $this->list(['sort' => 'name'])->assertSeeInOrder(['ANI WIJAYA', 'BAYU SAPUTRA', 'CITRA LESTARI']);
        $this->list(['sort' => 'priority'])->assertSeeInOrder(['ANI WIJAYA', 'BAYU SAPUTRA', 'CITRA LESTARI']);

        // Urutan yang bukan bawaan tampil sebagai chip dan judul kolomnya menandai arahnya.
        $html = $this->list(['sort' => 'pemohon', 'arah' => 'desc'])->assertSee('Pemohon · Z → A')->getContent();
        $this->assertMatchesRegularExpression('/<th data-col="pemohon"\s+aria-sort="descending"/', $html);
    }

    public function test_filters_match_the_columns_and_stay_when_searching(): void
    {
        $started = $this->submit('DEWI KARTIKA', 'High', ['badan_usaha' => 'CV TOP SELULAR']);
        $this->submit('EKO PRASETYO');
        OdDocument::where('document_request_id', $started->id)->update(['stage' => OdDocument::STAGE_PROGRESS, 'pic_user_id' => $this->leader->id]);

        $this->list(['tahap' => OdDocument::STAGE_PROGRESS])
            ->assertSee('DEWI KARTIKA')->assertDontSee('EKO PRASETYO')
            ->assertSee('<span class="dt-chip-value">On Progress</span>', false)
            ->assertSee('<input type="hidden" name="tahap" value="On Progress">', false);
        $this->list(['badan_usaha' => 'CV TOP SELULAR'])->assertSee('DEWI KARTIKA')->assertDontSee('EKO PRASETYO');
        $this->list(['pic' => (string) $this->leader->id])->assertSee('DEWI KARTIKA')->assertDontSee('EKO PRASETYO');
        $this->list(['search' => 'prasetyo'])->assertSee('EKO PRASETYO')->assertDontSee('DEWI KARTIKA');

        $this->list(['tahap' => OdDocument::STAGE_DONE])
            ->assertDontSee('DEWI KARTIKA')->assertDontSee('EKO PRASETYO')
            ->assertSee('Tidak ada permintaan yang cocok');
    }

    public function test_unknown_or_malformed_query_values_are_ignored(): void
    {
        $this->submit('FAJAR NUGROHO');

        $this->actingAs($this->leader)->get(route('od-report.requests.index').'?sort[]=x&arah[]=y&kategori[]=1&tahap[]=Selesai&search[]=a')
            ->assertOk()->assertSee('FAJAR NUGROHO');
        $this->list(['sort' => 'kolom-asing', 'arah' => 'miring', 'tahap' => 'Bukan', 'pic' => '999', 'kategori' => '999'])
            ->assertSee('FAJAR NUGROHO')->assertDontSee('dt-chip-value', false);
        // Kolom asing dengan arah yang sah: tetap urutan bawaan, tanpa chip urutan.
        $this->list(['sort' => 'kolom-asing', 'arah' => 'asc'])->assertDontSee('Urutan:');
    }
}
