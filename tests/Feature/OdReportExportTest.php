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
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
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

    public function test_yearly_achievement_export_has_one_tab_per_month_from_january_to_december(): void
    {
        $this->document($this->staff, 'JD Januari', 'JD', month: '2026-01');
        $this->document($this->leader, 'SOP Januari', 'SOP', OdDocumentStatus::TYPE_DONE, '2026-01');
        $this->document($this->staff, 'IK Desember', 'IK', month: '2026-12');
        $this->document($this->staff, 'SOP Tahun Lalu', 'SOP', month: '2025-12');
        $this->document($this->staff, 'SOP Tahun Depan', 'SOP', month: '2027-01');

        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'yearly', 'bulan' => '2026-11'])->assertSessionHas('info');

        $file = $this->leader->notifications()->sole()->data;
        $this->assertSame('ACHIEVEMENT BUSDEV 2026.xlsx', $file['download_name']);

        $workbook = IOFactory::load(Storage::disk('local')->path($file['download_path']));
        $this->assertSame(
            ["JAN'2026", "FEB'2026", "MAR'2026", "APRIL'2026", "MEI'2026", "JUN'2026", "JUL'2026", "AGT'2026", "SEP'2026", "OKT'2026", "NOV'2026", "DES'2026"],
            $workbook->getSheetNames(),
        );
        $header = ['NO', 'POSISI', 'ACHIEVEMENT', 'BADAN USAHA', 'Keterangan'];
        $rows = fn (int $sheet) => $workbook->getSheet($sheet)->toArray(null, false, false);
        $this->assertSame([
            $header,
            [1, 'Organization Development Leader', 'SOP Januari', 'PT SMI', 'Release'],
            [1, 'Organization Development Staff', 'JD Januari', 'PT SMI', 'Proses Approval'],
        ], $rows(0));
        foreach (range(1, 10) as $emptyMonth) {
            $this->assertSame([$header], $rows($emptyMonth));
        }
        $this->assertSame([$header, [1, 'Organization Development Staff', 'IK Desember', 'PT SMI', 'Proses Approval']], $rows(11));
    }

    public function test_yearly_achievement_export_gives_staff_only_their_own_documents(): void
    {
        $this->document($this->leader, 'SOP Leader', 'SOP', month: '2026-03');
        $this->document($this->staff, 'IK Staff', 'IK', month: '2026-03');

        $march = (new OdAchievementYearExport($this->staff, '2026'))->sheets()[2];
        $this->assertSame(['ACHIEVEMENT', 'IK Staff'], array_column($march->array(), 2));
    }

    public function test_yearly_export_is_offered_on_approval_dokumen_for_each_year_with_documents(): void
    {
        $this->document($this->staff, 'IK 2025', 'IK', month: '2025-03');
        $this->document($this->staff, 'IK Januari', 'IK', month: '2026-01');
        $this->document($this->staff, 'IK Mei', 'IK', month: '2026-05');
        $this->document($this->leader, 'SOP 2024', 'SOP', month: '2024-07');

        $years = function (User $user): array {
            $html = $this->actingAs($user)->get(route('od-report.documents.index'))->assertOk()->getContent();
            preg_match_all('/name="bulan" value="([^"]+)"/', $html, $matches);

            return $matches[1];
        };
        $this->assertSame(['2026-01', '2025-01', '2024-01'], $years($this->leader));
        $this->assertSame(['2026-01', '2025-01'], $years($this->staff));

        $this->actingAs($this->leader)->post(route('od-report.export'), ['type' => 'yearly', 'bulan' => '2025-01'])->assertSessionHas('info');
        $this->assertSame('ACHIEVEMENT BUSDEV 2025.xlsx', $this->leader->notifications()->sole()->data['download_name']);

        // Monthly Report tinggal ekspor bulan yang dipilih.
        $this->actingAs($this->leader)->get(route('od-report.monthly'))->assertOk()
            ->assertSee('Ekspor Achievement')->assertDontSee('value="yearly"', false)->assertDontSee('Ekspor Achievement Tahunan');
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
