<?php

namespace Tests\Feature;

use App\Enums\CameraStatus;
use App\Exports\TrainingStepSheet;
use App\Exports\TrainingSummarySheet;
use App\Jobs\GenerateExportFile;
use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Models\TrainingParticipant;
use App\Models\TrainingQuizResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Support\ReadsTrainingRekap;
use Tests\TestCase;

/**
 * Rekap pelatihan (tombol Ekspor Rekap) dibaca dari depan: sheet Hasil Keseluruhan merangkum tiap peserta dalam satu
 * baris per koordinator dan rincian tiap langkah ada di sheet sendiri.
 */
class TrainingRekapWorkbookTest extends TestCase
{
    use ReadsTrainingRekap;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'admin')->sole();
    }

    private function training(): Training
    {
        return Training::create([
            'title' => 'Sosialisasi SOP Toko', 'trainer_id' => $this->admin->id, 'training_date' => '2026-12-11',
            'start_time' => '14:30', 'end_time' => '16:00', 'meeting_link' => 'https://zoom.us/j/123456789',
            'has_attendance' => true, 'has_pretest' => true, 'has_posttest' => true, 'has_evaluation' => false,
        ]);
    }

    private function staff(string $name, ?User $boss = null): User
    {
        return User::factory()->staff()->create(['nama_lengkap' => $name, 'approval_id' => $boss?->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function join(Training $training, User $user, string $attendance, ?float $pretest = null, ?float $posttest = null, array $attributes = []): TrainingParticipant
    {
        $participant = TrainingParticipant::createFor($training, $user->id);
        $participant->update(['attendance_status' => $attendance, ...$attributes]);

        foreach (['pretest' => $pretest, 'posttest' => $posttest] as $phase => $score) {
            if ($score !== null) {
                TrainingQuizResult::create([
                    'training_id' => $training->id, 'user_id' => $user->id, 'training_participant_id' => $participant->id,
                    'phase' => $phase, 'total_questions' => 10, 'correct_answers' => (int) ($score / 10), 'score' => $score, 'mc_score' => $score,
                    'essay_status' => 'none', 'attempt_count' => 1, 'submitted_at' => now(),
                ]);
            }
        }

        return $participant;
    }

    /** Warna latar sel sebuah baris; null bila tidak diberi warna. */
    private function fill(Worksheet $sheet, int $row): ?string
    {
        $fill = $sheet->getStyle('A'.$row)->getFill();

        return $fill->getFillType() === Fill::FILL_NONE ? null : $fill->getStartColor()->getARGB();
    }

    public function test_camera_categories_in_recap_do_not_change_attendance(): void
    {
        $training = $this->training();
        $labels = [0 => 'OFFCAM', 43 => 'TIDAK FULL ONCAM', 47 => 'TIDAK FULL ONCAM', 50 => 'TIDAK FULL ONCAM', 51 => 'ONCAM'];
        foreach ($labels as $percent => $label) {
            $this->join($training, $this->staff("Peserta {$percent}"), 'hadir', 90, 90, [
                'camera_status' => CameraStatus::fromChecks($percent, 100), 'camera_on_percent' => $percent,
            ]);
        }
        $rows = $this->rekapSummaryRows($training->fresh());
        foreach ($labels as $percent => $label) {
            $row = $rows["Peserta {$percent}"];
            $this->assertSame(['Hadir', $label], [$row['Kehadiran'], $row['Keterangan']]);
        }
    }

    public function test_legacy_portal_recap_separates_missing_attendance_from_conflicting_records(): void
    {
        $training = $this->training();
        $empty = $this->join($training, $this->staff('Kosong'), 'pending');
        $this->join($training, $this->staff('Ada nilai'), 'pending', 0, 90);
        $this->join($training, $this->staff('Ada bukti'), 'tidak_hadir', 90, 90, [
            'camera_status' => 'off_cam', 'attendance_proof' => 'attendance_proofs/test.jpg',
        ]);
        $this->travelTo($training->training_date->copy()->setTime(15, 0));
        $this->assertSame('Belum Absen', $this->rekapSummaryRows($training->fresh())['Kosong']['Kehadiran']);
        $this->travelTo($training->training_date->copy()->addDay());
        $rows = $this->rekapSummaryRows($training->fresh());
        $this->assertSame('Tidak Hadir', $rows['Kosong']['Kehadiran']);
        $this->assertSame('Perlu dicek', $rows['Ada nilai']['Kehadiran']);
        $this->assertSame('Perlu dicek', $rows['Ada bukti']['Kehadiran']);
        $this->assertStringContainsString('Ada bukti presensi', $rows['Ada bukti']['Keterangan']);
        $this->assertSame('pending', $empty->refresh()->attendance_status);
    }

    public function test_preview_review_filter_and_final_workbook_agree_after_trainer_correction(): void
    {
        $training = $this->training();
        $this->travelTo($training->training_date->copy()->setTime(15, 0));
        $this->join($training, $this->staff('Kosong'), 'pending');
        $check = $this->join($training, $this->staff('Peserta tes'), 'pending', 80);
        $stats = route('training.live-stats', $training);
        $this->actingAs($this->admin)->getJson($stats)->assertJson(['pending' => 2, 'review' => 0]);
        $this->getJson($stats.'?preview=1')->assertJson(['absent' => 1, 'review' => 1]);
        $this->post(route('training.status', $training), ['status' => 'completed'])->assertSessionHas('success');
        $this->getJson($stats)->assertJson(['absent' => 1, 'review' => 1, 'pending' => 0]);
        $this->get(route('training.show', $training).'?presensi=review')->assertOk()
            ->assertViewHas('participants', fn ($rows) => $rows->pluck('id')->all() === [$check->id]);
        $this->post(route('training.update-attendance', [$training, $check]), [
            'attendance_status' => 'tidak_hadir', 'attendance_notes' => 'Izin dinas luar',
        ])->assertSessionHas('success');
        $this->getJson($stats)->assertJson(['absent' => 2, 'review' => 0]);
        $row = $this->rekapSummaryRows($training->fresh())['Peserta tes'];
        $this->assertSame(['Tidak Hadir', 'Izin dinas luar'], [$row['Kehadiran'], $row['Keterangan']]);
    }

    public function test_front_sheet_groups_participants_by_coordinator_and_lists_what_is_missing(): void
    {
        $training = $this->training();

        $this->travelTo($training->training_date->copy()->addDay());

        // Rudi koordinator: atasannya (Mira) bukan peserta. Hana di bawahnya, Adi di bawah Hana, dan Cici di bawah
        // kepala toko yang bukan peserta: semuanya tetap tim Rudi.
        $rudi = $this->staff('Rudi Koordinator', $this->staff('Mira Manajer'));
        $hana = $this->staff('Hana Kepala Toko', $rudi);
        $adi = $this->staff('Adi Staf', $hana);
        $cici = $this->staff('Cici Staf', $this->staff('Tika Kepala Toko', $rudi));
        $zaki = $this->staff('Zaki Keluar', $rudi);
        // Atasan Dedi bukan peserta dan tidak ada atasannya yang ikut; Eka belum punya atasan di master User.
        $dedi = $this->staff('Dedi Lepas', $this->staff('Oki Atasan Luar'));
        $eka = $this->staff('Eka Tanpa Atasan');

        $this->join($training, $eka, 'hadir', 100, 100);
        $this->join($training, $rudi, 'hadir', 90, 90);
        $this->join($training, $zaki, 'hadir');
        $this->join($training, $cici, 'hadir', 80, 70, ['camera_status' => 'partial', 'camera_on_percent' => 40]);
        $this->join($training, $dedi, 'tidak_hadir', attributes: ['attendance_notes' => 'Izin sakit']);
        $this->join($training, $hana, 'hadir', 60, 100);
        $this->join($training, $adi, 'pending');
        $zaki->delete();

        // Rekap tidak boleh memuat relasi satu per satu per peserta.
        Model::handleLazyLoadingViolationUsing(fn ($model, string $relation) => throw new LogicException("Lazy loaded [{$relation}]"));
        $training = $training->fresh();
        $rows = $this->rekapSummaryRows($training);

        // Per koordinator menurut nama, anggota tim menurut nama dengan koordinatornya di baris terakhir, dan peserta
        // tanpa koordinator paling akhir.
        $this->assertSame(
            ['Dedi Lepas', 'Adi Staf', 'Cici Staf', 'Hana Kepala Toko', 'Zaki Keluar', 'Rudi Koordinator', 'Eka Tanpa Atasan'],
            array_keys($rows),
        );
        $this->assertSame(
            ['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'Posisi', 'Koordinator', 'Kehadiran', 'Nilai Pretest (0-100)', 'Nilai Posttest (0-100)', 'Keterangan'],
            array_keys($rows['Adi Staf']),
        );
        $brief = fn (string $name) => array_values(array_intersect_key($rows[$name], array_flip(['Koordinator', 'Kehadiran', 'Nilai Pretest (0-100)', 'Nilai Posttest (0-100)', 'Keterangan'])));
        $this->assertSame(['Oki Atasan Luar', 'Tidak Hadir', '-', '-', 'Izin sakit'], $brief('Dedi Lepas'));
        $this->assertSame(['Rudi Koordinator', 'Tidak Hadir', '-', '-', '-'], $brief('Adi Staf'));
        $this->assertSame(['Rudi Koordinator', 'Hadir', 80.0, 70.0, 'TIDAK FULL ONCAM'], $brief('Cici Staf'));
        $this->assertSame(['Rudi Koordinator', 'Hadir', 60.0, 100.0, '-'], $brief('Hana Kepala Toko'));
        // Peserta yang sudah dinonaktifkan tetap tercantum dengan namanya.
        $this->assertSame(['Rudi Koordinator', 'Hadir', '-', '-', 'Karyawan nonaktif - Belum pretest - Belum posttest'], $brief('Zaki Keluar'));
        $this->assertSame(['Rudi Koordinator', 'Hadir', 90.0, 90.0, '-'], $brief('Rudi Koordinator'));
        $this->assertSame(['-', 'Hadir', 100.0, 100.0, '-'], $brief('Eka Tanpa Atasan'));
        $this->assertSame(range(1, 7), array_column($rows, 'No'));

        // File jadinya: ringkasan di depan, rincian per langkah dalam urutan langkahnya.
        $workbook = $this->rekapSpreadsheet($training);
        $this->assertSame(['Hasil Keseluruhan', 'Hasil Pretest', 'Presensi', 'Hasil Posttest'], $workbook->getSheetNames());

        // Hanya informasi pelatihan di atas tabel. Judul kolom tetap di baris 7.
        $front = $workbook->getSheetByName('Hasil Keseluruhan');
        $this->assertSame(7, $this->rekapHeadingRow($front));
        $info = [];
        foreach (range(2, 5) as $line) {
            $info[$front->getCell("A{$line}")->getValue()] = $front->getCell("C{$line}")->getValue();
            $this->assertNull($front->getCell("F{$line}")->getValue());
            $this->assertNull($front->getCell("G{$line}")->getValue());
        }
        $this->assertSame('Sosialisasi SOP Toko', $info['Topik Pelatihan']);
        $this->assertSame('11-12-2026', $info['Tanggal']);
        $this->assertSame('14:30 - 16:00 WIB', $info['Waktu']);
        // Baris koordinator dan karyawan nonaktif diberi warna; nilai di bawah rata-rata ditulis merah.
        $first = $this->rekapHeadingRow($front) + 1;
        $rowOf = fn (string $name) => $first + array_search($name, array_keys($rows), true);
        $this->assertSame(TrainingSummarySheet::COORDINATOR_FILL, $this->fill($front, $rowOf('Rudi Koordinator')));
        $this->assertSame(TrainingSummarySheet::INACTIVE_FILL, $this->fill($front, $rowOf('Zaki Keluar')));
        $this->assertNull($this->fill($front, $rowOf('Hana Kepala Toko')));
        $red = fn (string $cell) => $front->getStyle($cell)->getFont()->getColor()->getARGB() === TrainingSummarySheet::LOW_SCORE_FONT;
        $this->assertSame(
            [true, false, true, true, false],
            [$red('H'.$rowOf('Hana Kepala Toko')), $red('I'.$rowOf('Hana Kepala Toko')), $red('H'.$rowOf('Cici Staf')), $red('I'.$rowOf('Cici Staf')), $red('I'.$rowOf('Rudi Koordinator'))],
        );

        // Sheet rincian memakai urutan dan nomor peserta yang sama dengan sheet depan.
        foreach (['Hasil Pretest', 'Presensi', 'Hasil Posttest'] as $title) {
            $sheet = $workbook->getSheetByName($title);
            $names = array_map(fn (int $offset) => $sheet->getCell('C'.(TrainingStepSheet::DATA_START + $offset))->getValue(), range(0, 6));
            $this->assertSame(array_keys($rows), $names, $title);
            $this->assertSame([1, 7], [$sheet->getCell('A'.TrainingStepSheet::DATA_START)->getValue(), $sheet->getCell('A'.(TrainingStepSheet::DATA_START + 6))->getValue()], $title);
        }
        $this->assertSame('Tidak Hadir', $workbook->getSheetByName('Presensi')->getCell('F'.TrainingStepSheet::DATA_START)->getValue());
    }

    public function test_recap_only_counts_the_steps_the_training_uses(): void
    {
        // Tatap muka, hanya presensi dan posttest: tidak ada kolom kamera, pretest, maupun evaluasi.
        $training = Training::create([
            'title' => 'Praktik Display Toko', 'trainer_id' => $this->admin->id, 'training_date' => '2026-12-11',
            'start_time' => '09:00', 'end_time' => '10:00',
            'has_attendance' => true, 'has_pretest' => false, 'has_posttest' => true, 'has_evaluation' => false,
        ]);
        $this->join($training, $this->staff('Adi Staf'), 'hadir', posttest: 0, attributes: ['camera_status' => 'off_cam', 'camera_on_percent' => 0]);

        $sheets = $this->rekapSheets($training->fresh());
        $this->assertSame(['Hasil Keseluruhan', 'Presensi', 'Hasil Posttest'], array_keys($sheets));
        $this->assertSame(
            ['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'Posisi', 'Koordinator', 'Kehadiran', 'Nilai Posttest (0-100)', 'Keterangan'],
            $sheets['Hasil Keseluruhan']->headings(),
        );
        // Nilai 0 berarti mengerjakan dan salah semua: tetap lengkap, dan tidak tertukar dengan "-" (belum mengerjakan).
        $row = $this->rekapSummaryRows($training->fresh())['Adi Staf'];
        $this->assertSame([0.0, '-'], [$row['Nilai Posttest (0-100)'], $row['Keterangan']]);

        // Tanpa langkah apa pun rekap tetap jadi: hanya daftar peserta dan timnya.
        $training->update(['has_attendance' => false, 'has_posttest' => false]);
        $sheets = $this->rekapSheets($training->fresh());
        $this->assertSame(['Hasil Keseluruhan'], array_keys($sheets));
        $this->assertSame(['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'Posisi', 'Koordinator', 'Keterangan'], $sheets['Hasil Keseluruhan']->headings());
        $this->assertSame(['Hasil Keseluruhan'], $this->rekapSpreadsheet($training->fresh())->getSheetNames());
    }

    public function test_recap_survives_an_approval_line_that_loops_and_a_training_without_participants(): void
    {
        $training = $this->training();
        $this->assertSame(
            ['Hasil Keseluruhan', 'Hasil Pretest', 'Presensi', 'Hasil Posttest'],
            $this->rekapSpreadsheet($training)->getSheetNames(),
        );

        // Asep dan Beni saling menjadi atasan (data master yang keliru): rekap tetap selesai, masing-masing menyebut
        // yang lain sebagai koordinatornya.
        $asep = $this->staff('Asep');
        $beni = $this->staff('Beni', $asep);
        $asep->update(['approval_id' => $beni->id]);
        $this->join($training, $asep, 'hadir', 80, 80);
        $this->join($training, $beni, 'hadir', 80, 80);

        $rows = $this->rekapSummaryRows($training->fresh());
        $this->assertSame(['Beni', 'Asep'], [$rows['Asep']['Koordinator'], $rows['Beni']['Koordinator']]);
    }

    private function exportAs(User $requester, Training $training): Spreadsheet
    {
        $disk = Storage::fake('local');
        (new GenerateExportFile($requester->id, GenerateExportFile::TRAINING, $training->id))->handle();
        $file = collect($disk->allFiles(GenerateExportFile::DIRECTORY))->sole();

        return IOFactory::load($disk->path($file));
    }

    private function chat(Training $training, string $provider, string $meetingCode, string $sentTime, string $sender, string $message): void
    {
        TrainingMeetingChatMessage::insert([
            'training_id' => $training->id, 'provider' => $provider, 'meeting_code' => $meetingCode, 'sent_time' => $sentTime,
            'sender' => $sender, 'message' => $message, 'fingerprint' => hash('sha256', $meetingCode.$sentTime.$sender.$message), 'created_at' => now(),
        ]);
    }

    public function test_recap_ends_with_every_saved_public_chat_for_users_who_manage_the_training(): void
    {
        config(['excel.exports.chunk_size' => 10]);
        $training = $this->training();
        $this->join($training, $this->staff('Sari'), 'hadir', 80, 90);
        $this->chat($this->training(), 'zoom', '123456789', '2026-12-11 10:00:00', 'Pelatihan Lain', 'Tidak ikut rekap ini');

        $this->chat($training, 'zoom', '123456789', '2026-12-11 14:35:00', 'Host Zoom', "Selamat siang\nSilakan isi presensi");
        $this->chat($training, 'google_meet', '0012345678', '09:00:07', '+6281234567890', '0');
        $this->chat($training, 'zoom', '123456789', '2026-12-11 14:36:00', '007', '=SUM(1,2)');
        foreach (range(4, 35) as $number) {
            $this->chat($training, 'zoom', '123456789', '14:37:00', 'Peserta', "Pesan {$number}");
        }

        $editor = User::factory()->staff()->create();
        $editor->givePermissionTo(['ViewAny:Training', 'View:Training', 'Update:Training']);
        $this->actingAs($this->staff('Pembaca'));
        $workbook = $this->exportAs($editor, $training);

        $this->assertSame(['Hasil Keseluruhan', 'Hasil Pretest', 'Presensi', 'Hasil Posttest', 'Chat Publik'], $workbook->getSheetNames());
        $sheet = $workbook->getSheetByName('Chat Publik');
        $this->assertSame([
            ['No', 'Platform', 'Kode Meeting', 'Waktu', 'Pengirim', 'Pesan'],
            [1, 'Zoom', '123456789', '2026-12-11 14:35:00', 'Host Zoom', "Selamat siang\nSilakan isi presensi"],
            [2, 'Google Meet', '0012345678', '09:00:07', '+6281234567890', '0'],
            [3, 'Zoom', '123456789', '2026-12-11 14:36:00', '007', '=SUM(1,2)'],
        ], $sheet->rangeToArray('A1:F4', calculateFormulas: false, formatData: false, returnCellRef: false));
        foreach (['C3', 'D3', 'E3', 'F3', 'E4', 'F4'] as $cell) {
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($cell)->getDataType(), $cell);
        }
        $this->assertSame([36, 35, 'Pesan 35'], [$sheet->getHighestRow(), $sheet->getCell('A36')->getValue(), $sheet->getCell('F36')->getValue()]);
        $this->assertTrue($sheet->getStyle('F2')->getAlignment()->getWrapText());
        $this->assertSame('A2', $sheet->getFreezePane());
        $this->assertSame('A1:F36', $sheet->getAutoFilter()->getRange());

        $editor->revokePermissionTo('Update:Training');
        $this->assertNull($this->exportAs($editor, $training)->getSheetByName('Chat Publik'));
    }

    public function test_recap_leaves_out_public_chat_for_view_only_users_and_trainings_without_chat(): void
    {
        $training = $this->training();
        $plain = ['Hasil Keseluruhan', 'Hasil Pretest', 'Presensi', 'Hasil Posttest'];
        $this->assertSame($plain, $this->exportAs($this->admin, $training)->getSheetNames());

        $this->chat($training, 'zoom', '123456789', '2026-12-11 14:35:00', 'Host Zoom', 'Rahasia pengelola');
        $viewer = User::factory()->staff()->create();
        $viewer->givePermissionTo(['ViewAny:Training', 'View:Training']);

        $this->actingAs($this->admin);
        $this->assertSame($plain, $this->exportAs($viewer, $training)->getSheetNames());
        $this->assertSame([...$plain, 'Chat Publik'], $this->exportAs($this->admin, $training)->getSheetNames());
    }
}
