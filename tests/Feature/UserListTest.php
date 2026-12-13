<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// Daftar User memakai tabel yang sama dengan Permintaan Masuk: satu kolom satu data, kolom dipilih pengguna, dan
// pencarian/filter/urutan dijalankan di database lewat query string.
class UserListTest extends TestCase
{
    private const NAMES = ['ANDI WIJAYA', 'BUDI SANTOSO', 'CITRA LESTARI'];

    private User $admin;

    private User $andi;

    private User $budi;

    private User $citra;

    private Area $otherArea;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 09:00:00');

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->otherArea = Area::create(['name' => 'CV TOP SELULAR']);
        $accounting = Divisi::create(['name' => 'Accounting', 'area_id' => $this->otherArea->id]);

        $this->citra = User::factory()->jabatan('CHIEF')->create([
            'nama_lengkap' => 'CITRA LESTARI', 'username' => 'citra', 'employee_id' => '25.01.003', 'area_id' => 1, 'divisi_id' => 1,
            // Email ditetapkan supaya alamat acak dari factory (mis. brandi@example.com) tidak ikut cocok saat dicari.
            'email' => 'citra@example.com', 'last_seen' => '2026-11-15 08:00:00',
        ]);
        $this->andi = User::factory()->jabatan('MANAGER')->create([
            'nama_lengkap' => 'ANDI WIJAYA', 'username' => 'andi', 'employee_id' => '25.01.002', 'area_id' => 1, 'divisi_id' => 1,
            'email' => 'andi@example.com', 'approval_id' => $this->citra->id, 'last_seen' => '2026-11-10 08:00:00',
        ]);
        $this->budi = User::factory()->staff()->create([
            'nama_lengkap' => 'BUDI SANTOSO', 'username' => 'budi', 'employee_id' => '25.01.001', 'area_id' => $this->otherArea->id,
            'divisi_id' => $accounting->id, 'no_hp' => '081299998888', 'email' => 'budi@example.com', 'approval_id' => $this->andi->id,
        ]);
    }

    /** Nama di kolom Nama lengkap, berurutan seperti di tabel (hanya user buatan tes ini). */
    private function names(array $query = []): array
    {
        $html = $this->list($query)->getContent();
        preg_match_all('/<td data-col="nama"[^>]*>\s*<(?:a|span)[^>]*>([^<]+)</', $html, $matches);

        return array_values(array_intersect(array_map('trim', $matches[1]), self::NAMES));
    }

    private function list(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('user.index', $query))->assertOk();
    }

    public function test_each_field_has_its_own_column_between_the_checkbox_and_the_actions(): void
    {
        $html = $this->list()->getContent();

        $this->assertStringContainsString('data-table="user"', $html);
        // Kotak centang paling depan, kolom data, lalu Aksi di ujung.
        $this->assertMatchesRegularExpression('/<tr>\s*<th class="dt-col-select">.*?<th data-col="nama".*<th class="text-right col-sticky-end">Aksi<\/th>\s*<\/tr>/s', $html);
        $this->assertMatchesRegularExpression('/<td data-col="nama" class="dt-col-primary">\s*<a href="[^"]*\/user\/'.$this->andi->id.'\/edit" class="dt-primary-link/', $html);
        $this->assertStringContainsString('<td data-col="no_hp" class="dt-num">081299998888</td>', $html);
        $this->assertMatchesRegularExpression('/<td data-col="approval">\s*<span[^>]*>CITRA LESTARI<\/span>/', $html);
        // Jabatan dan peran akses adalah dua kolom yang berbeda.
        $this->assertMatchesRegularExpression('/<td data-col="jabatan">\s*<span class="badge badge-secondary">MANAGER<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="peran">\s*<span class="badge badge-primary">User<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="peran">\s*<span class="badge badge-danger">Super Admin<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="terakhir_aktif" class="dt-num">\s*10\/11\/2026 08:00\s*<\/td>/', $html);

        // Kolom tambahan menunggu dipilih dari tombol Kolom; yang lain tampil.
        $this->assertStringContainsString('[data-table=user] table [data-col=ditambahkan]', $html);
        $this->assertStringNotContainsString('[data-table=user] table [data-col=email]', $html);
        $this->assertStringContainsString('data-dt-action="toggle" data-dt-key="ditambahkan"', $html);
        $this->assertStringNotContainsString('data-dt-key="nama"', $html);
    }

    public function test_rows_sort_by_any_column_in_the_database_with_blanks_last(): void
    {
        $this->assertSame(['ANDI WIJAYA', 'BUDI SANTOSO', 'CITRA LESTARI'], $this->names());
        $this->assertSame(['CITRA LESTARI', 'BUDI SANTOSO', 'ANDI WIJAYA'], $this->names(['sort' => 'username', 'arah' => 'desc']));
        $this->assertSame(['BUDI SANTOSO', 'ANDI WIJAYA', 'CITRA LESTARI'], $this->names(['sort' => 'id_karyawan', 'arah' => 'asc']));

        // Divisi dan approval line diurutkan dari namanya; yang kosong tetap di bawah ke arah mana pun.
        $this->assertSame(['BUDI SANTOSO', 'ANDI WIJAYA', 'CITRA LESTARI'], $this->names(['sort' => 'divisi', 'arah' => 'asc']));
        $this->assertSame(['BUDI SANTOSO', 'ANDI WIJAYA', 'CITRA LESTARI'], $this->names(['sort' => 'approval', 'arah' => 'asc']));
        $this->assertSame(['ANDI WIJAYA', 'BUDI SANTOSO', 'CITRA LESTARI'], $this->names(['sort' => 'approval', 'arah' => 'desc']));

        // Jabatan menurut levelnya: "naik" berarti tertinggi dulu.
        $this->assertSame(['CITRA LESTARI', 'ANDI WIJAYA', 'BUDI SANTOSO'], $this->names(['sort' => 'jabatan', 'arah' => 'asc']));
        $this->assertSame(['BUDI SANTOSO', 'ANDI WIJAYA', 'CITRA LESTARI'], $this->names(['sort' => 'jabatan', 'arah' => 'desc']));

        // Yang belum pernah aktif selalu di bawah.
        $this->assertSame(['CITRA LESTARI', 'ANDI WIJAYA', 'BUDI SANTOSO'], $this->names(['sort' => 'terakhir_aktif']));
        $this->assertSame(['ANDI WIJAYA', 'CITRA LESTARI', 'BUDI SANTOSO'], $this->names(['sort' => 'terakhir_aktif', 'arah' => 'asc']));

        $this->list(['sort' => 'jabatan', 'arah' => 'asc'])
            ->assertSee('Jabatan · Tertinggi dulu')
            ->assertSee('<th data-col="jabatan"  aria-sort="ascending"', false);
    }

    public function test_columns_without_meaningful_order_cannot_be_sorted(): void
    {
        $html = $this->list()->getContent();

        // Menu judulnya hanya geser/sembunyikan, dan kolomnya tidak ada di panel Urutkan.
        $this->assertMatchesRegularExpression('/<th data-col="cakupan"\s+class="dt-th">\s*<div class="dropdown">.*?<div class="dropdown-menu dt-th-menu">\s*<button type="button" class="dropdown-item" data-dt-action="left"/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<a [^>]*data-field="cakupan"/', $html);

        // Tautan yang tetap memintanya: urutan bawaan (nama, naik), tanpa chip urutan.
        $this->assertSame(['ANDI WIJAYA', 'BUDI SANTOSO', 'CITRA LESTARI'], $this->names(['sort' => 'cakupan', 'arah' => 'desc']));
        $this->list(['sort' => 'cakupan', 'arah' => 'desc'])->assertDontSee('Urutan:');
    }

    public function test_filters_use_the_existing_parameters_and_show_as_chips(): void
    {
        $manager = Jabatan::named('MANAGER');

        $this->assertSame(['ANDI WIJAYA'], $this->names(['jabatan_id' => $manager->id]));
        $this->list(['jabatan_id' => $manager->id])
            ->assertSee('<span class="dt-chip-value">MANAGER</span>', false)
            ->assertSee('<input type="hidden" name="jabatan_id" value="'.$manager->id.'">', false);

        // Filter Peran memakai role_id, yang ditautkan dari halaman Peran & Hak Akses.
        $this->andi->assignRole(Role::TRAINER);
        $trainer = Role::findByName(Role::TRAINER, 'web');
        $this->assertSame(['ANDI WIJAYA'], $this->names(['role_id' => $trainer->id]));
        $this->list(['role_id' => $trainer->id])->assertSee('<span class="dt-chip-value">Trainer</span>', false);

        $this->assertSame(['BUDI SANTOSO'], $this->names(['area_id' => $this->otherArea->id]));
        $this->assertSame(['ANDI WIJAYA'], $this->names(['approval_id' => $this->citra->id]));
        $this->assertSame(['ANDI WIJAYA', 'CITRA LESTARI'], $this->names(['divisi_id' => 1]));

        // Pencarian mencakup nama, username, ID karyawan, email, dan No. HP.
        $this->assertSame(['BUDI SANTOSO'], $this->names(['search' => '25.01.001']));
        $this->assertSame(['ANDI WIJAYA'], $this->names(['search' => 'andi@example']));
        $this->assertSame(['BUDI SANTOSO'], $this->names(['search' => '9999888']));
        $this->list(['search' => 'tidak-ada-yang-cocok'])->assertSee('Tidak ada user yang cocok');
    }

    public function test_unknown_or_malformed_query_values_are_ignored(): void
    {
        $this->assertSame(self::NAMES, $this->names(['area_id' => 999, 'jabatan_id' => 'x', 'sort' => 'password', 'arah' => 'naik']));
        $this->list(['area_id' => 999])->assertDontSee('dt-chip-value', false);

        $this->actingAs($this->admin)->get('/user?sort[]=nama&arah[]=desc&area_id[]=1&search[]=andi&tab[]=arsip')->assertOk();
    }

    public function test_archive_tab_has_no_checkboxes_and_stays_open_while_searching(): void
    {
        $this->budi->delete();

        $html = $this->list(['tab' => 'arsip'])->getContent();

        $this->assertStringNotContainsString('class="row-check"', $html);
        $this->assertStringNotContainsString('class="dt-col-select"', $html);
        $this->assertStringNotContainsString('id="userSelection"', $html);
        $this->assertStringContainsString('<input type="hidden" name="tab" value="arsip">', $html);
        // User yang diarsipkan tidak bisa diedit, jadi namanya bukan tautan.
        $this->assertMatchesRegularExpression('/<td data-col="nama" class="dt-col-primary">\s*<span class="dt-primary-text/', $html);
        $this->assertStringContainsString('Aktifkan', $html);
        $this->assertSame(['BUDI SANTOSO'], $this->names(['tab' => 'arsip']));
    }
}
