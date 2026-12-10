<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Models\Area;
use App\Models\Divisi;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\DokumenType;
use App\Models\LearningModule;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// Daftar yang datanya bisa banyak memakai tabel yang sama dengan Permintaan Masuk dan User (x-data-table): satu kolom
// satu data, kolom dipilih pengguna, pencarian/filter/urutan lewat query string, dan jumlah baris per halaman yang
// diingat per tabel.
class DataTableListsTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->admin = User::where('username', 'admin')->firstOrFail();
    }

    private function page(string $route, array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route($route, $query))->assertOk();
    }

    /**
     * Isi kolom utama tiap baris, berurutan seperti di tabel.
     *
     * @return list<string>
     */
    private function primary(string $route, string $column, array $query = []): array
    {
        preg_match_all('/<td data-col="'.$column.'" class="dt-col-primary">.*?<(?:a|span)[^>]*>([^<]+)</s', $this->page($route, $query)->getContent(), $matches);

        return array_map(fn (string $text) => html_entity_decode(trim($text)), $matches[1]);
    }

    private function training(string $title, array $attributes = []): Training
    {
        return Training::create([
            'title' => $title, 'trainer_id' => $this->admin->id, 'training_date' => '2026-12-10',
            'start_time' => '09:00', 'end_time' => '10:30', 'setup_completed_at' => now(), ...$attributes,
        ]);
    }

    public function test_rows_per_page_can_be_chosen_and_is_remembered_per_table(): void
    {
        foreach (range(1, 12) as $number) {
            $this->training(sprintf('Pelatihan %02d', $number));
        }

        // Bawaan 25 baris: semuanya tampil dalam satu halaman.
        $this->assertCount(12, $this->primary('training.index', 'topik'));
        $this->page('training.index')->assertSee('data-per-page="10"', false)->assertSee('25 baris');

        // Nilai di luar pilihan diabaikan dan tidak diingat.
        $this->assertCount(12, $this->primary('training.index', 'topik', ['per_page' => 100000]));
        $this->page('training.index', ['per_page' => 7])->assertCookieMissing('dt_per_page_pelatihan');
        $this->actingAs($this->admin)->get('/training?per_page[]=10')->assertOk();

        $response = $this->page('training.index', ['per_page' => 10]);
        $response->assertCookie('dt_per_page_pelatihan', '10')->assertSee('Total 12 pelatihan');
        $this->assertCount(10, $this->primary('training.index', 'topik', ['per_page' => 10]));
        $this->assertCount(2, $this->primary('training.index', 'topik', ['per_page' => 10, 'page' => 2]));

        // Tanpa parameternya, pilihan yang diingat tetap berlaku, tetapi hanya untuk tabel itu.
        $other = $this->actingAs($this->admin)->withCookie('dt_per_page_user', '10')->get(route('training.index'))->assertOk();
        $this->assertSame(12, substr_count($other->getContent(), '<td data-col="topik"'));
        $remembered = $this->actingAs($this->admin)->withCookie('dt_per_page_pelatihan', '10')->get(route('training.index'))->assertOk();
        $this->assertSame(10, substr_count($remembered->getContent(), '<td data-col="topik"'));
    }

    public function test_reference_lists_offer_rows_per_page_too(): void
    {
        $this->page('user.index', ['per_page' => 50])->assertCookie('dt_per_page_user', '50')->assertSee('50 baris');
        $this->page('od-report.requests.index')->assertSee('data-per-page="100"', false);
    }

    public function test_training_list_filters_sorts_and_keeps_status_tabs_in_sync(): void
    {
        $this->admin->update(['nama_lengkap' => 'ADMIN UTAMA']);
        $trainer = User::factory()->staff()->create(['nama_lengkap' => 'RINA PEMATERI']);
        $this->training('Alfa Tatap Muka', ['training_date' => '2026-12-01']);
        $this->training('Beta Zoom', ['training_date' => '2026-12-05', 'meeting_link' => 'https://zoom.us/j/123', 'meeting_platform' => 'zoom',
            'trainer_id' => $trainer->id, 'status' => TrainingStatus::Completed]);
        $this->training('Gama Meet', ['training_date' => '2026-12-09', 'meeting_link' => 'https://meet.google.com/abc-defg-hij', 'meeting_platform' => 'google_meet',
            'status' => TrainingStatus::Ongoing]);

        $html = $this->page('training.index')->getContent();
        $this->assertStringContainsString('data-table="pelatihan"', $html);
        $this->assertMatchesRegularExpression('/<td data-col="tanggal" class="dt-num">09\/12\/2026<\/td>/', $html);
        $this->assertStringContainsString('<th class="text-right col-sticky-end">Aksi</th>', $html);

        // Bawaan: jadwal terbaru dulu.
        $this->assertSame(['Gama Meet', 'Beta Zoom', 'Alfa Tatap Muka'], $this->primary('training.index', 'topik'));
        $this->assertSame(['Alfa Tatap Muka', 'Beta Zoom', 'Gama Meet'], $this->primary('training.index', 'topik', ['sort' => 'topik', 'arah' => 'asc']));
        $this->assertSame(['Beta Zoom', 'Gama Meet', 'Alfa Tatap Muka'], $this->primary('training.index', 'topik', ['sort' => 'pemateri', 'arah' => 'desc']));
        // Status mengikuti perjalanan pelatihan: dijadwalkan, berlangsung, selesai.
        $this->assertSame(['Alfa Tatap Muka', 'Gama Meet', 'Beta Zoom'], $this->primary('training.index', 'topik', ['sort' => 'status', 'arah' => 'asc']));

        $this->assertSame(['Beta Zoom'], $this->primary('training.index', 'topik', ['status' => 'completed']));
        $this->assertSame(['Beta Zoom'], $this->primary('training.index', 'topik', ['pemateri' => $trainer->id]));
        $this->assertSame(['Alfa Tatap Muka'], $this->primary('training.index', 'topik', ['platform' => 'tatap_muka']));
        $this->assertSame(['Gama Meet'], $this->primary('training.index', 'topik', ['platform' => 'google_meet']));
        $this->assertSame(['Beta Zoom'], $this->primary('training.index', 'topik', ['search' => 'rina']));

        // Rentang tanggal: salah satu batas boleh kosong, dan tampil sebagai chip.
        $this->assertSame(['Gama Meet', 'Beta Zoom'], $this->primary('training.index', 'topik', ['tanggal_dari' => '2026-12-05']));
        $this->assertSame(['Beta Zoom'], $this->primary('training.index', 'topik', ['tanggal_dari' => '2026-12-02', 'tanggal_sampai' => '2026-12-05']));
        $this->page('training.index', ['tanggal_dari' => '2026-12-02', 'tanggal_sampai' => '2026-12-05'])
            ->assertSee('<span class="dt-chip-value">02/12/2026 – 05/12/2026</span>', false)
            ->assertSee('<input type="hidden" name="tanggal_dari" value="2026-12-02">', false);
        $this->page('training.index', ['tanggal_sampai' => '2026-12-01'])->assertSee('Sampai 01/12/2026');

        // Tab status menghitung menurut pencarian dan filter lain, dan mempertahankannya di tautannya.
        $this->page('training.index', ['platform' => 'zoom'])
            ->assertSee('data-tab="semua" data-count="1"', false)->assertSee('data-tab="completed" data-count="1"', false)
            ->assertSee('data-tab="ongoing" data-count="0"', false)
            ->assertSee('platform=zoom&amp;status=completed', false);

        // Nilai tak dikenal diabaikan, bukan membuat error.
        $this->assertCount(3, $this->primary('training.index', 'topik', ['status' => 'x', 'tanggal_dari' => '2026-13-45', 'sort' => 'waktu']));
        $this->page('training.index', ['search' => 'tidak-ada-yang-cocok'])->assertSee('Tidak ada pelatihan yang cocok');
    }

    // MySQL (only_full_group_by) menolak GROUP BY yang masih memilih kolom lain; SQLite di tes ini tidak, jadi bentuk
    // query-nya yang diperiksa.
    public function test_status_tab_counts_select_only_the_grouped_column(): void
    {
        $this->admin->setOdReportAccess(User::OD_LEADER);
        $grouped = [];
        DB::listen(function ($query) use (&$grouped) {
            if (str_contains($query->sql, 'group by')) {
                $grouped[] = $query->sql;
            }
        });

        $this->page('training.index');
        $this->actingAs($this->admin->fresh())->get(route('od-report.documents.index'))->assertOk();

        $this->assertCount(2, $grouped);
        foreach ($grouped as $sql) {
            $this->assertMatchesRegularExpression('/^select "(status|od_document_status_id)", count\(\*\) as total from /', $sql);
        }
    }

    public function test_document_list_is_paginated_and_filters_by_division_role_type_and_status(): void
    {
        $finance = Divisi::create(['name' => 'Finance', 'area_id' => 1]);
        $sop = DokumenType::create(['name' => 'SOP']);
        $staff = Role::findByName('STAFF', 'web');

        Document::create(['name' => 'Alur Kas', 'divisi_id' => $finance->id, 'document_type' => $sop->id, 'path' => 'kas.pdf', 'role_id' => $staff->id, 'version' => 3]);
        Document::create(['name' => 'Buku Saku', 'divisi_id' => 1, 'document_type' => 1, 'path' => 'saku.pdf', 'is_active' => false]);
        $deleted = Document::create(['name' => 'Catatan Lama', 'divisi_id' => 1, 'document_type' => 1, 'path' => 'lama.pdf']);
        $deleted->delete();

        $html = $this->page('document.index')->getContent();
        $this->assertStringContainsString('data-table="dokumen"', $html);
        $this->assertMatchesRegularExpression('/<td data-col="jabatan">\s*<span class="dt-truncate" title="SEMUA JABATAN">/', $html);
        $this->assertMatchesRegularExpression('/<td data-col="status">\s*<span class="badge badge-secondary">Nonaktif<\/span>/', $html);

        $this->assertSame(['Alur Kas', 'Buku Saku'], $this->primary('document.index', 'nama'));
        $this->assertSame(['Buku Saku', 'Alur Kas'], $this->primary('document.index', 'nama', ['sort' => 'nama', 'arah' => 'desc']));
        $this->assertSame(['Alur Kas', 'Buku Saku'], $this->primary('document.index', 'nama', ['sort' => 'versi', 'arah' => 'desc']));
        $this->assertSame(['Alur Kas', 'Buku Saku'], $this->primary('document.index', 'nama', ['sort' => 'divisi', 'arah' => 'asc']));

        // Parameter lama (divisi_id, doctype_id) tetap berlaku.
        $this->assertSame(['Alur Kas'], $this->primary('document.index', 'nama', ['divisi_id' => $finance->id]));
        $this->assertSame(['Alur Kas'], $this->primary('document.index', 'nama', ['doctype_id' => $sop->id]));
        $this->assertSame(['Alur Kas'], $this->primary('document.index', 'nama', ['role_id' => $staff->id]));
        $this->assertSame(['Buku Saku'], $this->primary('document.index', 'nama', ['role_id' => 'semua']));
        $this->assertSame(['Buku Saku'], $this->primary('document.index', 'nama', ['status' => 'nonaktif']));
        $this->assertSame(['Alur Kas', 'Buku Saku'], $this->primary('document.index', 'nama', ['kuis' => 'tidak']));
        $this->assertSame([], $this->primary('document.index', 'nama', ['kuis' => 'ada']));
        $this->assertSame(['Buku Saku'], $this->primary('document.index', 'nama', ['search' => 'saku']));

        // Tab Terhapus tetap terbuka saat mencari atau memfilter.
        $this->assertSame(['Catatan Lama'], $this->primary('document.index', 'nama', ['tab' => 'terhapus']));
        $this->page('document.index', ['tab' => 'terhapus'])
            ->assertSee('<input type="hidden" name="tab" value="terhapus">', false)
            ->assertSee('tab=terhapus&amp;status=aktif', false);

        // Daftarnya dibagi per halaman, tidak lagi memuat semua dokumen sekaligus.
        foreach (range(1, 12) as $number) {
            Document::create(['name' => sprintf('Dokumen %02d', $number), 'divisi_id' => 1, 'document_type' => 1, 'path' => "d{$number}.pdf"]);
        }
        $this->assertCount(10, $this->primary('document.index', 'nama', ['per_page' => 10]));
        $this->page('document.index', ['per_page' => 10])->assertSee('Total 14 dokumen');
    }

    public function test_approval_document_list_keeps_old_links_and_respects_who_may_see_what(): void
    {
        $leader = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $leader->setOdReportAccess(User::OD_LEADER);
        $staff = User::factory()->staff()->create(['nama_lengkap' => 'STAFF OD']);
        $staff->setOdReportAccess(User::OD_STAFF);
        $open = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN);
        $done = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE);

        $document = fn (string $title, User $pic, array $attributes = []) => OdDocument::create([
            'title' => $title, 'jenis' => 'SOP', 'od_document_status_id' => $open->id, 'pic_user_id' => $pic->id,
            'submitted_at' => '2026-12-01', 'month' => '2026-12', ...$attributes,
        ]);
        $document('SOP Gudang', $leader->fresh(), ['badan_usaha' => 'PT SATU', 'submitted_at' => '2026-12-03']);
        $document('IK Kasir', $staff->fresh(), ['jenis' => 'IK', 'badan_usaha' => 'PT DUA', 'submitted_at' => '2026-12-08', 'od_document_status_id' => $done->id]);
        $document('SOP Retur', $staff->fresh(), ['submitted_at' => '2026-11-20', 'catatan' => 'Menunggu tanda tangan']);

        $list = fn (User $user, array $query = []) => $this->actingAs($user->fresh())->get(route('od-report.documents.index', $query))->assertOk();
        $titles = function (User $user, array $query = []) use ($list) {
            preg_match_all('/<td data-col="judul" class="dt-col-primary">.*?<span[^>]*>([^<]+)</s', $list($user, $query)->getContent(), $matches);

            return array_map('trim', $matches[1]);
        };

        $list($leader)->assertSee('data-table="approval-dokumen"', false)->assertSee('<th data-col="badan_usaha"', false);

        // Bawaan: terbaru diajukan dulu. Staff hanya melihat dokumennya sendiri, juga saat memfilter.
        $this->assertSame(['IK Kasir', 'SOP Gudang', 'SOP Retur'], $titles($leader));
        $this->assertSame(['IK Kasir', 'SOP Retur'], $titles($staff));
        $this->assertSame(['SOP Retur'], $titles($staff, ['jenis' => 'SOP']));

        // Tautan lama: sort new/old/open, status, dan jenis.
        $this->assertSame(['SOP Retur', 'SOP Gudang', 'IK Kasir'], $titles($leader, ['sort' => 'old']));
        $this->assertSame(['SOP Gudang', 'SOP Retur', 'IK Kasir'], $titles($leader, ['sort' => 'open']));
        $this->assertSame(['IK Kasir'], $titles($leader, ['status' => $done->id]));
        $this->assertSame(['SOP Gudang', 'SOP Retur'], $titles($leader, ['jenis' => 'SOP']));

        $this->assertSame(['SOP Gudang'], $titles($leader, ['badan_usaha' => 'PT SATU']));
        $this->assertSame(['IK Kasir', 'SOP Gudang'], $titles($leader, ['diajukan_dari' => '2026-12-01']));
        $this->assertSame(['SOP Retur'], $titles($leader, ['search' => 'retur']));
        $this->assertSame(['IK Kasir', 'SOP Gudang', 'SOP Retur'], $titles($leader, ['sort' => 'judul', 'arah' => 'asc']));
        // Catatan kosong selalu di bawah.
        $this->assertSame('SOP Retur', $titles($leader, ['sort' => 'catatan', 'arah' => 'desc'])[0]);

        // Tab status menghitung menurut filter lain.
        $list($leader, ['jenis' => 'SOP'])->assertSee('data-tab="semua" data-count="2"', false)
            ->assertSee('data-tab="'.$done->id.'" data-count="0"', false);
    }

    public function test_learning_module_list_filters_by_status_mode_and_target_division(): void
    {
        $finance = Divisi::create(['name' => 'Finance', 'area_id' => 1]);
        $published = LearningModule::create(['title' => 'Alur Kas', 'passing_score' => 80, 'is_published' => true]);
        $published->divisis()->attach($finance);
        Carbon::setTestNow('2026-12-11 09:00:00');
        LearningModule::create(['title' => 'Budaya Kerja', 'passing_score' => 60, 'quiz_mode' => LearningModule::MODE_GAME]);

        $html = $this->page('learning-module.index')->getContent();
        $this->assertStringContainsString('data-table="modul-belajar"', $html);
        $this->assertMatchesRegularExpression('/<td data-col="divisi">\s*<span class="dt-truncate" title="Finance">/', $html);
        $this->assertStringContainsString('<td data-col="kkm" class="dt-num">80</td>', $html);

        // Bawaan: modul terbaru dulu.
        $this->assertSame(['Budaya Kerja', 'Alur Kas'], $this->primary('learning-module.index', 'judul'));
        $this->assertSame(['Alur Kas', 'Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['sort' => 'kkm', 'arah' => 'desc']));
        $this->assertSame(['Alur Kas', 'Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['sort' => 'status', 'arah' => 'asc']));

        $this->assertSame(['Alur Kas'], $this->primary('learning-module.index', 'judul', ['status' => 'terbit']));
        $this->assertSame(['Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['mode' => 'game']));
        $this->assertSame(['Alur Kas'], $this->primary('learning-module.index', 'judul', ['divisi_id' => $finance->id]));
        $this->assertSame(['Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['divisi_id' => 'semua']));
        $this->assertSame(['Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['dibuat_dari' => '2026-12-11']));
        $this->assertSame(['Budaya Kerja'], $this->primary('learning-module.index', 'judul', ['search' => 'budaya']));
    }

    public function test_document_builder_list_filters_by_category_author_and_department(): void
    {
        $leader = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $leader->setOdReportAccess(User::OD_LEADER);
        $staff = User::factory()->staff()->create(['nama_lengkap' => 'STAFF OD']);
        $staff->setOdReportAccess(User::OD_STAFF);
        $policy = DocumentCategory::create(['code' => 'KEB', 'name' => 'Kebijakan', 'is_active' => true, 'sort' => 98]);
        $form = DocumentCategory::create(['code' => 'FRM', 'name' => 'Formulir', 'is_active' => true, 'sort' => 99]);

        DocumentDraft::create(['document_category_id' => $policy->id, 'user_id' => $leader->id, 'title' => 'Kebijakan Cuti', 'department' => 'HR', 'document_number' => 'KEB-001']);
        Carbon::setTestNow('2026-12-11 09:00:00');
        DocumentDraft::create(['document_category_id' => $form->id, 'user_id' => $staff->id, 'title' => 'Form Lembur', 'department' => 'Finance']);

        $titles = function (User $user, array $query = []) {
            $html = $this->actingAs($user->fresh())->get(route('document-builder.index', $query))->assertOk()->getContent();
            preg_match_all('/<td data-col="judul" class="dt-col-primary">\s*<a[^>]*>([^<]+)</', $html, $matches);

            return array_map('trim', $matches[1]);
        };

        $this->actingAs($leader->fresh())->get(route('document-builder.index'))->assertOk()
            ->assertSee('data-table="dokumen-builder"', false)
            ->assertSee('<td data-col="nomor">', false);

        // Bawaan: yang terakhir diperbarui dulu. Staff hanya melihat drafnya sendiri.
        $this->assertSame(['Form Lembur', 'Kebijakan Cuti'], $titles($leader));
        $this->assertSame(['Form Lembur'], $titles($staff));
        // Penyusun lain bukan pilihan bagi staff, jadi filternya diabaikan dan tidak membuka draf orang lain.
        $this->assertSame(['Form Lembur'], $titles($staff, ['penyusun' => $leader->id]));

        $this->assertSame(['Kebijakan Cuti'], $titles($leader, ['kategori' => $policy->id]));
        $this->assertSame(['Kebijakan Cuti'], $titles($leader, ['penyusun' => $leader->id]));
        $this->assertSame(['Form Lembur'], $titles($leader, ['departemen' => 'Finance']));
        $this->assertSame(['Kebijakan Cuti'], $titles($leader, ['search' => 'KEB-001']));
        $this->assertSame(['Form Lembur'], $titles($leader, ['diperbarui_dari' => '2026-12-11']));
        $this->assertSame(['Form Lembur', 'Kebijakan Cuti'], $titles($leader, ['sort' => 'judul', 'arah' => 'asc']));
        // Nomor dokumen kosong selalu di bawah.
        $this->assertSame(['Kebijakan Cuti', 'Form Lembur'], $titles($leader, ['sort' => 'nomor', 'arah' => 'desc']));
    }

    public function test_division_list_filters_by_area_and_head_and_sorts_by_headcount(): void
    {
        $area = Area::create(['name' => 'CV TOP SELULAR']);
        $head = User::factory()->staff()->create(['nama_lengkap' => 'KEPALA FINANCE']);
        $finance = Divisi::create(['name' => 'Finance', 'area_id' => $area->id, 'manager_id' => $head->id]);
        User::factory()->staff()->count(2)->create(['divisi_id' => $finance->id]);
        Divisi::create(['name' => 'Gudang', 'area_id' => 1]);

        $names = fn (array $query = []) => array_values(array_intersect($this->primary('divisi.index', 'nama', $query), ['Finance', 'Gudang']));

        $this->page('divisi.index')->assertSee('data-table="divisi"', false)->assertSee('<td data-col="karyawan" class="dt-num">2</td>', false);

        $this->assertSame(['Finance', 'Gudang'], $names());
        $this->assertSame(['Gudang', 'Finance'], $names(['sort' => 'nama', 'arah' => 'desc']));
        $this->assertSame(['Gudang', 'Finance'], $names(['sort' => 'karyawan', 'arah' => 'asc']));
        // Yang belum punya kepala divisi selalu di bawah.
        $this->assertSame(['Finance', 'Gudang'], $names(['sort' => 'kepala', 'arah' => 'desc']));

        $this->assertSame(['Finance'], $names(['area_id' => $area->id]));
        $this->assertSame(['Finance'], $names(['kepala' => 'ada']));
        $this->assertSame(['Gudang'], $names(['kepala' => 'kosong']));
        $this->assertSame(['Finance'], $names(['search' => 'kepala finance']));
    }

    public function test_document_category_list_filters_by_status_pic_and_use_and_sorts_by_counts(): void
    {
        $pic = User::factory()->staff()->create(['nama_lengkap' => 'PIC KEBIJAKAN']);
        $used = DocumentCategory::create(['code' => 'ZKB', 'name' => 'Kebijakan', 'is_active' => true, 'sort' => 98, 'needs_observation' => true]);
        $used->pics()->attach($pic);
        DocumentCategory::create(['code' => 'ZNT', 'name' => 'Notulen', 'is_active' => false, 'sort' => 99]);
        OdDocument::create([
            'title' => 'Kebijakan Cuti', 'jenis' => $used->code, 'od_document_status_id' => OdDocumentStatus::value('id'),
            'pic_user_id' => $pic->id, 'submitted_at' => '2026-12-01', 'month' => '2026-12',
        ]);

        $codes = fn (array $query = []) => array_values(array_intersect($this->primary('document-category.index', 'kode', $query), ['ZKB', 'ZNT']));

        $this->page('document-category.index')->assertSee('data-table="kategori-dokumen"', false)
            ->assertSee('<td data-col="dokumen" class="dt-num">1</td>', false);

        // Tanpa urutan pilihan: menurut urutan di form pengajuan.
        $this->assertSame(['ZKB', 'ZNT'], $codes());
        $this->assertSame(['ZNT', 'ZKB'], $codes(['sort' => 'kode', 'arah' => 'desc']));
        $this->assertSame(['ZNT', 'ZKB'], $codes(['sort' => 'dokumen', 'arah' => 'asc']));

        $this->assertSame(['ZNT'], $codes(['status' => 'nonaktif']));
        $this->assertSame(['ZKB'], $codes(['pic' => $pic->id]));
        $this->assertSame(['ZKB'], $codes(['observasi' => 'ya']));
        $this->assertSame(['ZKB'], $codes(['pemakaian' => 'dipakai']));
        $this->assertSame(['ZNT'], $codes(['pemakaian' => 'belum']));
        $this->assertSame(['ZKB'], $codes(['search' => 'pic kebijakan']));
    }

    public function test_master_lists_filter_by_use_and_sort_by_their_counts(): void
    {
        $used = Area::create(['name' => 'ZZ PT TERPAKAI']);
        Area::create(['name' => 'ZZ PT KOSONG']);
        User::factory()->staff()->count(2)->create(['area_id' => $used->id]);
        Divisi::create(['name' => 'ZZ Gudang', 'area_id' => $used->id]);

        $names = fn (array $query = []) => array_values(array_intersect($this->primary('area.index', 'nama', $query), ['ZZ PT TERPAKAI', 'ZZ PT KOSONG']));

        $this->page('area.index', ['search' => 'terpakai'])->assertSee('data-table="area"', false)
            ->assertSee('<td data-col="karyawan" class="dt-num">2</td>', false)
            ->assertSee('<td data-col="divisi" class="dt-num">1</td>', false);

        $this->assertSame(['ZZ PT KOSONG', 'ZZ PT TERPAKAI'], $names());
        $this->assertSame(['ZZ PT TERPAKAI', 'ZZ PT KOSONG'], $names(['sort' => 'nama', 'arah' => 'desc']));
        $this->assertSame(['ZZ PT TERPAKAI', 'ZZ PT KOSONG'], $names(['sort' => 'karyawan', 'arah' => 'desc', 'search' => 'ZZ PT']));
        $this->assertSame(['ZZ PT TERPAKAI'], $names(['karyawan' => 'ada']));
        $this->assertSame(['ZZ PT KOSONG'], $names(['divisi' => 'kosong', 'search' => 'ZZ PT']));

        // Posisi dan Tipe Dokumen memakai tabel yang sama dengan hitungannya sendiri.
        $this->page('position.index')->assertSee('data-table="posisi"', false)->assertSee('data-col="karyawan"', false);
        $this->page('dokumentype.index', ['dokumen' => 'kosong'])->assertSee('data-table="tipe-dokumen"', false)
            ->assertSee('Belum dipakai dokumen');
    }
}
