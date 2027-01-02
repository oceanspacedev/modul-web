<?php

namespace Tests\Feature;

use App\Exports\DocumentRequestExport;
use App\Exports\OdAchievementExport;
use App\Exports\OdAchievementYearExport;
use App\Exports\OdWeeklyExport;
use App\Jobs\GenerateExportFile;
use App\Models\DocumentRequest;
use App\Models\OdActivity;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\OdSetting;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Notifications\BackgroundTaskFinished;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * Ekspor Excel OD Report mengikuti template tim (Weekly Report dan ACHIEVEMENT BUSDEV).
 */
class OdReportExportTest extends TestCase
{
    private User $leader;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');

        $this->leader = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $this->leader->assignRole(Role::OD_LEADER);
        $this->staff = User::factory()->staff()->create(['nama_lengkap' => 'STAFF OD']);
        $this->staff->assignRole(Role::OD_STAFF);
        $this->leader = $this->leader->fresh();
        $this->staff = $this->staff->fresh();
    }

    private function sheet(object $export): Worksheet
    {
        Storage::disk('local')->put('od.xlsx', Excel::raw($export, ExcelFormat::XLSX));

        return IOFactory::load(Storage::disk('local')->path('od.xlsx'))->getSheet(0);
    }

    private function activity(User $user, string $date, string $name, string $result = 'Done'): void
    {
        OdActivity::create(['user_id' => $user->id, 'date' => $date, 'name' => $name, 'result' => $result, 'saved_at' => now()]);
    }

    private function document(User $pic, string $title, string $jenis, string $statusType = OdDocumentStatus::TYPE_OPEN, string $month = '2026-11'): void
    {
        OdDocument::create([
            'title' => $title, 'jenis' => $jenis, 'badan_usaha' => 'PT SMI', 'pic_user_id' => $pic->id, 'submitted_at' => today(), 'month' => $month,
            'od_document_status_id' => OdDocumentStatus::firstOfType($statusType)->id,
        ]);
    }

    private function yearDocument(string $title, string $jenis, string $submitted, array $attributes = [], string $status = OdDocumentStatus::TYPE_OPEN): void
    {
        OdDocument::create([
            'title' => $title, 'jenis' => $jenis, 'badan_usaha' => 'PT SMI', 'pic_user_id' => $this->staff->id, 'submitted_at' => $submitted,
            'month' => substr($submitted, 0, 7), 'od_document_status_id' => OdDocumentStatus::firstOfType($status)->id, ...$attributes,
        ]);
    }

    public function test_weekly_export_follows_the_team_template(): void
    {
        $this->activity($this->leader, '2026-11-02', 'review sop gudang');
        $this->activity($this->staff, '2026-11-03', 'drafting ik retur');
        $this->activity($this->staff, '2026-11-04', 'drafting ik retur');
        $this->activity($this->staff, '2026-11-10', '=rumus jahat');

        $export = new OdWeeklyExport($this->leader, '2026-11');
        $sheet = $this->sheet($export);

        $this->assertSame('NOV 1-4 (2026)', $export->title());
        $this->assertSame(['Posisi', 'Week 1 (31 Oktober - 06 November 2026)'], [$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue()]);
        $this->assertSame('Organization Development Leader', $sheet->getCell('A2')->getValue());
        $this->assertSame('REVIEW SOP GUDANG', $sheet->getCell('B2')->getValue());
        $this->assertSame('Organization Development Staff', $sheet->getCell('A3')->getValue());
        // Pekerjaan yang sama dalam satu minggu jadi satu baris.
        $this->assertSame('DRAFTING IK RETUR', $sheet->getCell('B3')->getValue());
        $this->assertSame('', (string) $sheet->getCell('B4')->getValue());
        $this->assertSame('Week 2 (07 - 13 November 2026)', $sheet->getCell('B5')->getValue());
        $this->assertSame('=RUMUS JAHAT', $sheet->getCell('B6')->getValue());
        $this->assertSame('FFF4B084', $sheet->getStyle('A1')->getFill()->getStartColor()->getARGB());

        // Staff hanya mengekspor pekerjaannya sendiri.
        $staffSheet = $this->sheet(new OdWeeklyExport($this->staff, '2026-11'));
        $this->assertSame('DRAFTING IK RETUR', $staffSheet->getCell('B2')->getValue());
    }

    public function test_achievement_export_groups_documents_by_type_under_leader_and_staff(): void
    {
        // Seperti data asli: posisi semua PIC sama, dan PIC-nya tidak menentukan kelompok.
        $position = Position::create(['name' => 'ORGANIZATION DEVELOPMENT']);
        User::whereKey([$this->leader->id, $this->staff->id])->update(['position_id' => $position->id]);

        $this->document($this->leader, 'IK Retur', 'IK', OdDocumentStatus::TYPE_DONE);
        $this->document($this->staff, 'Skema Insentif', 'Dokumen Lainnya');
        $this->document($this->leader, 'Memo Kebijakan', 'MEMO');
        $this->document($this->staff, 'SOP Gudang', 'SOP', OdDocumentStatus::TYPE_DONE);
        $this->document($this->staff, 'Batal saja', 'SE', OdDocumentStatus::TYPE_CANCEL);
        $this->document($this->staff, 'SE Pinjaman', 'SE');
        $this->document($this->staff, 'IK Stok', 'IK');
        $this->document($this->leader, 'SOP Kanvas', 'SOP');
        $this->document($this->staff, 'JD Admin', 'JD');

        $export = new OdAchievementExport($this->leader, '2026-11');
        $sheet = $this->sheet($export);

        $this->assertSame("NOV'2026", $export->title());
        $this->assertSame(['NO', 'POSISI', 'ACHIEVEMENT', 'BADAN USAHA', 'Keterangan'], $sheet->rangeToArray('A1:E1', null, false, false)[0]);
        $this->assertSame([
            [1, 'Organization Development Leader', 'SOP Gudang', 'PT SMI', 'Release'],
            [2, null, 'SOP Kanvas', 'PT SMI', 'Proses Approval'],
            [3, null, 'SE Pinjaman', 'PT SMI', 'Proses Approval'],
            [4, null, 'Memo Kebijakan', 'PT SMI', 'Proses Approval'],
            [5, null, 'Skema Insentif', 'PT SMI', 'Proses Approval'],
            [1, 'Organization Development Staff', 'JD Admin', 'PT SMI', 'Proses Approval'],
            [2, null, 'IK Retur', 'PT SMI', 'Release'],
            [3, null, 'IK Stok', 'PT SMI', 'Proses Approval'],
        ], $sheet->rangeToArray('A2:E9', null, false, false));
        $this->assertNull($sheet->getCell('C10')->getValue());
        $this->assertEqualsCanonicalizing(['B2:B6', 'B7:B9'], array_values($sheet->getMergeCells()));
    }

    public function test_achievement_export_leaves_out_a_group_without_documents(): void
    {
        $this->document($this->staff, 'IK Retur', 'IK');

        $sheet = $this->sheet(new OdAchievementExport($this->staff, '2026-11'));

        $this->assertSame([1, 'Organization Development Staff', 'IK Retur', 'PT SMI', 'Proses Approval'], $sheet->rangeToArray('A2:E2', null, false, false)[0]);
        $this->assertNull($sheet->getCell('C3')->getValue());
    }

    public function test_yearly_achievement_export_follows_the_team_list_with_one_tab_per_document_type(): void
    {
        $this->yearDocument('SOP Kedua', 'SOP', '2026-03-09', ['badan_usaha' => '-']);
        $this->yearDocument('SOP Pertama', 'SOP', '2026-01-06', ['received_at' => '2026-01-24', 'catatan' => 'esign'], OdDocumentStatus::TYPE_DONE);
        $this->yearDocument('SE Libur', 'SE', '2026-02-02', ['diproses_oleh' => 'Ibu Contoh'], OdDocumentStatus::TYPE_DONE);
        $this->yearDocument('Memo Dinas', 'MEMO', '2026-12-31', ['catatan' => 'Menunggu revisi']);
        $this->yearDocument('Berita Acara', 'Dokumen Lainnya', '2026-05-05');
        $this->yearDocument('JD Admin', 'JD', '2026-07-01');
        $this->yearDocument('SOP Batal', 'SOP', '2026-04-01', status: OdDocumentStatus::TYPE_CANCEL);
        // Tahun mengikuti tanggal penyerahan, bukan bulan di Monthly Report.
        $this->yearDocument('SOP Tahun Lalu', 'SOP', '2025-12-31', ['month' => '2026-01']);
        $this->yearDocument('SOP Tahun Depan', 'SOP', '2027-01-01', ['month' => '2026-12']);

        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'yearly', 'tahun' => '2026'])->assertSessionHas('info');

        $file = $this->leader->notifications()->sole()->data;
        $this->assertSame('Data Dokumen Rilis 2026 (SOP, SE, MI, IK dan JD).xlsx', $file['download_name']);

        $workbook = IOFactory::load(Storage::disk('local')->path($file['download_path']));
        $this->assertSame(['Data SOP', 'Data SE & MEMO', 'Data IK', 'Data Job Desk'], $workbook->getSheetNames());
        $rows = fn (string $tab, string $from) => $workbook->getSheetByName($tab)->rangeToArray($from.':'.$workbook->getSheetByName($tab)->getHighestDataColumn().$workbook->getSheetByName($tab)->getHighestDataRow(), null, false, false);
        $date = fn (string $date) => (int) Date::PHPToExcel($date);

        $header = [null, 'Judul', 'Jenis', 'Badan Usaha', 'Status', 'PIC', 'Tanggal Penyerahan', 'Tanggal Diterima', 'Keterangan'];
        $this->assertEquals([
            $header,
            [1, 'SOP Pertama', 'SOP', 'PT SMI', 'Released', 'STAFF OD', $date('2026-01-06'), $date('2026-01-24'), 'esign'],
            [2, 'SOP Kedua', 'SOP', null, 'Approval', 'STAFF OD', $date('2026-03-09'), null, null],
        ], $rows('Data SOP', 'A2'));
        $this->assertEquals([
            ['NO', 'Tanggal Penyerahan', 'Diserahkan Oleh', 'Diproses Oleh', 'Badan Usaha', 'Nama Dokumen', 'Status Dokumen', 'Keterangan Pending'],
            [1, $date('2026-02-02'), 'STAFF OD', 'Ibu Contoh', 'PT SMI', 'SE Libur', 'Released', null],
            [2, $date('2026-05-05'), 'STAFF OD', null, 'PT SMI', 'Berita Acara', 'Pending', null],
            [3, $date('2026-12-31'), 'STAFF OD', null, 'PT SMI', 'Memo Dinas', 'Pending', 'Menunggu revisi'],
        ], $rows('Data SE & MEMO', 'A1'));
        $this->assertSame([$header], $rows('Data IK', 'A2'));
        $this->assertSame('JD Admin', $workbook->getSheetByName('Data Job Desk')->getCell('B3')->getValue());

        // Tanggal bisa diurutkan dan difilter Excel; PIC disembunyikan seperti di file tim.
        $sop = $workbook->getSheetByName('Data SOP');
        $this->assertTrue(Date::isDateTime($sop->getCell('G3')));
        $this->assertFalse($sop->getColumnDimension('F')->getVisible());
    }

    public function test_yearly_achievement_export_gives_staff_only_their_own_documents(): void
    {
        $this->yearDocument('IK Leader', 'IK', '2026-03-02', ['pic_user_id' => $this->leader->id]);
        $this->yearDocument('IK Staff', 'IK', '2026-03-02');

        $ik = (new OdAchievementYearExport($this->staff, '2026'))->sheets()[2];
        $this->assertSame(['Judul', 'IK Staff'], array_column($ik->array(), 1));
    }

    public function test_yearly_export_is_offered_on_approval_dokumen_for_each_year_with_documents(): void
    {
        $this->yearDocument('IK 2025', 'IK', '2025-03-03');
        $this->yearDocument('IK Januari', 'IK', '2026-01-05');
        $this->yearDocument('IK Mei', 'IK', '2026-05-04');
        $this->yearDocument('SOP 2024', 'SOP', '2024-07-01', ['pic_user_id' => $this->leader->id]);

        $years = function (User $user): array {
            $html = $this->actingAs($user)->get(route('od-report.documents.index'))->assertOk()->getContent();
            preg_match_all('/name="tahun" value="([^"]+)"/', $html, $matches);

            return $matches[1];
        };
        $this->assertSame(['2026', '2025', '2024'], $years($this->leader));
        $this->assertSame(['2026', '2025'], $years($this->staff));

        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'yearly', 'tahun' => '2025'])->assertSessionHas('info');
        $this->assertSame('Data Dokumen Rilis 2025 (SOP, SE, MI, IK dan JD).xlsx', $this->leader->notifications()->sole()->data['download_name']);

        // Monthly Report tinggal ekspor bulan yang dipilih.
        $this->actingAs($this->leader)->get(route('od-report.monthly'))->assertOk()
            ->assertSee('Ekspor Achievement')->assertDontSee('value="yearly"', false)->assertDontSee('Ekspor Achievement Tahunan');
    }

    /** Menghubungkan sheet Approval Document; $csv null = sheet tidak bisa dibaca. */
    private function connectApprovalSheet(?string $csv): void
    {
        OdSetting::put([OdSetting::IMPORT_APPROVAL_LINK => 'https://docs.google.com/spreadsheets/d/'.str_repeat('a', 44).'/edit?gid=7#gid=7']);
        Http::fake(['docs.google.com/*' => $csv === null
            ? Http::response('<html>Login</html>', 200, ['Content-Type' => 'text/html'])
            : Http::response($csv, 200, ['Content-Type' => 'text/csv; charset=utf-8'])]);
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} notifikasi dan judul di tab SOP */
    private function exportYear(User $user, string $year): array
    {
        $this->actingAs($user)->post(route('od-report.export'), ['type' => 'yearly', 'tahun' => $year])->assertSessionHas('info');
        $data = $user->notifications()->sole()->data;
        $sheet = IOFactory::load(Storage::disk('local')->path($data['download_path']))->getSheetByName('Data SOP');

        return [$data, array_slice(array_column($sheet->toArray(), 1), 2)];
    }

    public function test_yearly_export_takes_the_latest_documents_from_the_approval_document_sheet(): void
    {
        $this->connectApprovalSheet("No,Judul,Jenis,Badan Usaha,Status,PIC,Tanggal Penyerahan,Tanggal Diterima,Keterangan\n"
            ."1,Baru Di Sheet,SOP,PT SMI,Released,,05/01/2026,07/01/2026,\n"
            ."2,Tahun Lalu,SOP,PT SMI,Released,,05/01/2025,07/01/2025,\n");
        $this->yearDocument('SOP Diketik', 'SOP', '2026-02-02');

        $this->actingAs($this->leader)->get(route('od-report.documents.index'))->assertSee('Data terbaru diambil dulu dari sheet Approval Document.');
        [$data, $titles] = $this->exportYear($this->leader, '2026');

        $this->assertSame(['Baru Di Sheet', 'SOP Diketik'], $titles);
        $this->assertSame(BackgroundTaskFinished::STATUS_SUCCESS, $data['status']);
        $this->assertStringContainsString('2 dokumen baru, 0 diperbarui', $data['message']);

        // Ekspor berikutnya tidak mencatat dokumen dua kali.
        $this->leader->notifications()->delete();
        [$data, $titles] = $this->exportYear($this->leader, '2026');
        $this->assertSame(['Baru Di Sheet', 'SOP Diketik'], $titles);
        $this->assertStringContainsString('sudah sama dengan sheet Approval Document', $data['message']);
    }

    public function test_yearly_export_still_works_when_the_sheet_cannot_be_read(): void
    {
        $this->connectApprovalSheet(null);
        $this->yearDocument('SOP Diketik', 'SOP', '2026-02-02');

        [$data, $titles] = $this->exportYear($this->leader, '2026');

        $this->assertSame(['SOP Diketik'], $titles);
        $this->assertSame(BackgroundTaskFinished::STATUS_PARTIAL, $data['status']);
        $this->assertStringContainsString('tidak bisa dibaca', $data['message']);
    }

    public function test_yearly_export_of_staff_does_not_import_the_sheet(): void
    {
        $this->connectApprovalSheet("Judul,Jenis,Tanggal Penyerahan\nBaru Di Sheet,SOP,05/01/2026\n");
        $this->yearDocument('SOP Diketik', 'SOP', '2026-02-02');

        $this->assertSame(['SOP Diketik'], $this->exportYear($this->staff, '2026')[1]);
        Http::assertNothingSent();
    }

    public function test_yearly_export_needs_a_year(): void
    {
        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'yearly'])->assertSessionHasErrors('tahun');
    }

    public function test_yearly_export_is_not_offered_without_documents(): void
    {
        $this->actingAs($this->staff)->get(route('od-report.documents.index'))->assertOk()->assertDontSee('Ekspor Achievement Tahunan');
    }

    public function test_monthly_report_only_counts_documents_from_approval_dokumen(): void
    {
        $this->document($this->staff, 'IK Retur', 'IK');
        // Pengajuan karyawan lain: PIC-nya terisi otomatis, tapi tidak dicatat tim OD.
        $request = DocumentRequest::create([
            'code' => 'IK-20261118-BBBB', 'nama' => 'Budi', 'divisi' => 'Purchasing', 'departemen' => 'SCM', 'jabatan' => 'Staff',
            'whatsapp' => '081234567890', 'email' => 'budi@example.com', 'tanggal' => today(), 'obs_tanggal_1' => '2026-11-20',
        ]);
        foreach ([OdDocumentStatus::TYPE_OPEN => 'Koreksi Stock', OdDocumentStatus::TYPE_DONE => 'Koreksi Selesai'] as $type => $title) {
            $request->processes()->create([
                'title' => $title, 'jenis' => 'IK', 'badan_usaha' => 'PT SATU MEDIA INDONESIA', 'pic_user_id' => $this->staff->id,
                'submitted_at' => today(), 'month' => '2026-11', 'stage' => 'On Progress', 'prioritas' => 'High',
                'od_document_status_id' => OdDocumentStatus::firstOfType($type)->id,
            ]);
        }

        foreach ([$this->leader, $this->staff] as $viewer) {
            $sheet = $this->sheet(new OdAchievementExport($viewer, '2026-11'));
            $this->assertSame('IK Retur', $sheet->getCell('C2')->getValue());
            $this->assertNull($sheet->getCell('C3')->getValue());

            $this->actingAs($viewer)->get(route('od-report.monthly', ['bulan' => '2026-11']))->assertOk()
                ->assertSee('IK Retur')->assertDontSee('Koreksi Stock')->assertDontSee('Koreksi Selesai')
                ->assertViewHas('doneDocs', 0)->assertViewHas('documents', fn ($documents) => $documents->count() === 1);
        }
    }

    public function test_request_export_has_one_row_per_process(): void
    {
        $request = DocumentRequest::create([
            'code' => 'IK-20261118-AAAA', 'nama' => 'Budi', 'divisi' => 'GA', 'departemen' => 'Warehouse', 'jabatan' => 'Staff',
            'whatsapp' => '081234567890', 'email' => 'budi@example.com', 'tanggal' => today(), 'obs_tanggal_1' => '2026-11-20',
        ]);
        foreach (['Penerimaan', 'Retur'] as $i => $title) {
            $request->processes()->create([
                'title' => $title, 'jenis' => 'IK', 'pic_user_id' => $this->staff->id, 'submitted_at' => today(), 'month' => '2026-11',
                'stage' => 'On Progress', 'prioritas' => 'High', 'sort' => $i,
                'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
            ]);
        }

        $sheet = $this->sheet(new DocumentRequestExport($this->leader));
        $this->assertSame('Kode', $sheet->getCell('A1')->getValue());
        $this->assertSame(['IK-20261118-AAAA', 'Badan usaha', '081234567890', 'Retur', 'On Progress'], [
            $sheet->getCell('A3')->getValue(), $sheet->getCell('H1')->getValue(), $sheet->getCell('J3')->getValue(), $sheet->getCell('M3')->getValue(), $sheet->getCell('S3')->getValue(),
        ]);
    }

    public function test_finished_export_lands_in_the_notification_inbox(): void
    {
        $this->document($this->leader, 'Memo Kebijakan', 'MEMO');

        foreach (['weekly', 'monthly', 'requests'] as $type) {
            $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => $type, 'bulan' => '2026-11'])->assertSessionHas('info');
        }

        $files = $this->leader->notifications()->get()->map(fn ($n) => $n->data['download_name'] ?? null);
        $this->assertCount(3, $files);
        $this->assertContains('Weekly Report November 2026.xlsx', $files);
        $this->assertContains('ACHIEVEMENT BUSDEV NOVEMBER 2026.xlsx', $files);
        $this->assertTrue($files->contains(fn ($name) => str_starts_with((string) $name, 'permintaan_dokumen_')));
    }

    public function test_export_button_queues_the_job_scoped_to_the_requesting_user(): void
    {
        Queue::fake();

        $this->actingAs($this->staff)->post(route('od-report.export'), ['type' => 'weekly', 'bulan' => '2026-11', 'user' => $this->leader->id])
            ->assertSessionHas('info');

        Queue::assertPushed(GenerateExportFile::class, fn (GenerateExportFile $job) => $job->type === GenerateExportFile::OD_WEEKLY
            && $job->userId === $this->staff->id
            && $job->filters === ['month' => '2026-11']);
    }

    public function test_export_carries_the_filters_that_are_active_on_the_weekly_screen(): void
    {
        Queue::fake();

        $this->actingAs($this->leader)->post(route('od-report.export'), [
            'type' => 'weekly', 'bulan' => '2026-11', 'minggu' => '2026-11-14', 'status' => 'Hold', 'search' => 'sop', 'user' => $this->staff->id,
        ])->assertSessionHas('info');

        Queue::assertPushed(GenerateExportFile::class, fn (GenerateExportFile $job) => $job->filters === [
            'month' => '2026-11', 'week' => '2026-11-14', 'status' => 'Hold', 'search' => 'sop', 'member_id' => $this->staff->id,
        ]);
    }

    public function test_weekly_screen_posts_the_filters_shown_next_to_the_export_button(): void
    {
        $this->activity($this->staff, '2026-11-10', 'Drafting IK retur');

        $this->actingAs($this->leader)->get(route('od-report.weekly', [
            'bulan' => '2026-11', 'minggu' => '2026-11-07', 'status' => 'Done', 'search' => 'retur',
        ]))->assertOk()
            ->assertSee('<input type="hidden" name="minggu" value="2026-11-07">', false)
            ->assertSee('<input type="hidden" name="status" value="Done">', false)
            ->assertSee('<input type="hidden" name="search" value="retur">', false);
    }

    public function test_weekly_export_only_contains_the_filtered_week_status_and_search(): void
    {
        $this->activity($this->leader, '2026-11-05', 'Review SOP gudang');
        $this->activity($this->staff, '2026-11-10', 'Drafting IK retur', 'Hold');
        $this->activity($this->staff, '2026-11-16', 'Drafting SOP baru');

        $week = $this->sheet(new OdWeeklyExport($this->leader, '2026-11', null, '2026-11-14'));
        $this->assertSame('Week 3 (14 - 20 November 2026)', $week->getCell('B1')->getValue());
        $this->assertSame('DRAFTING SOP BARU', $week->getCell('B2')->getValue());
        $this->assertNull($week->getCell('B3')->getValue());

        $hold = $this->sheet(new OdWeeklyExport($this->leader, '2026-11', null, null, 'Hold'));
        $this->assertSame('Week 2 (07 - 13 November 2026)', $hold->getCell('B1')->getValue());
        $this->assertSame('DRAFTING IK RETUR', $hold->getCell('B2')->getValue());
        $this->assertNull($hold->getCell('B3')->getValue());

        $search = $this->sheet(new OdWeeklyExport($this->leader, '2026-11', null, null, null, 'ik'));
        $this->assertSame('DRAFTING IK RETUR', $search->getCell('B2')->getValue());
        $this->assertNull($search->getCell('B3')->getValue());

        // Key minggu dari bulan lain tidak dipakai; ekspor kembali ke semua minggu bulan itu.
        $other = $this->sheet(new OdWeeklyExport($this->leader, '2026-11', null, '2026-12-05'));
        $this->assertSame('Week 1 (31 Oktober - 06 November 2026)', $other->getCell('B1')->getValue());
    }

    public function test_export_refuses_a_member_outside_the_od_team(): void
    {
        Queue::fake();
        $outsider = User::factory()->staff()->create(['nama_lengkap' => 'BUKAN TIM OD']);

        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'weekly', 'bulan' => '2026-11', 'user' => $outsider->id])
            ->assertSessionHasErrors('user');

        Queue::assertNothingPushed();

        // Id anggota tim tetap boleh.
        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'monthly', 'bulan' => '2026-11', 'user' => $this->staff->id])
            ->assertSessionHas('info');
        Queue::assertPushed(GenerateExportFile::class, fn (GenerateExportFile $job) => $job->filters === [
            'month' => '2026-11', 'member_id' => $this->staff->id,
        ]);
    }

    public function test_weekly_export_does_not_lazy_load_relations_when_activities_link_documents(): void
    {
        $doc = OdDocument::create([
            'title' => 'SOP Mutu Cabang',
            'jenis' => 'SOP',
            'badan_usaha' => 'PT SMI',
            'pic_user_id' => $this->staff->id,
            'submitted_at' => today(),
            'month' => '2026-11',
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
        ]);

        OdActivity::create([
            'user_id' => $this->staff->id,
            'od_document_id' => $doc->id,
            'date' => '2026-11-10',
            'name' => 'Menyusun SOP Mutu Cabang',
            'result' => 'Done',
            'saved_at' => now(),
        ]);

        Model::preventLazyLoading(true);
        Model::handleLazyLoadingViolationUsing(null);

        try {
            $rows = (new OdWeeklyExport($this->leader, '2026-11'))->array();
        } finally {
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) {
                Log::warning('Lazy loaded ['.$relation.'] on model ['.$model::class.'].');
            });
        }

        $this->assertSame(['Organization Development Staff', 'MENYUSUN SOP MUTU CABANG'], $rows[1]);
    }
}
