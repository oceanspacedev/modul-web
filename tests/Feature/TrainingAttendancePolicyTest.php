<?php

namespace Tests\Feature;

use App\Exports\TrainingStepColumns;
use App\Models\MeetingAccount;
use App\Models\Training;
use App\Models\TrainingMeetingEvent;
use App\Models\TrainingMeetingMonitor;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Services\WhatsAppService;
use App\Support\Meetings\MeetingAttendanceReport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ReadsTrainingRekap;
use Tests\TestCase;

/**
 * Cara presensi sebuah pelatihan dari awal sampai rekap: pelatih memilih presensi di portal atau dari kehadiran di
 * meeting saat membuat/mengubah pelatihan, memeriksa usulan di halaman meeting, dan rekapnya
 * menyebut dasar tiap keputusan.
 */
class TrainingAttendancePolicyTest extends TestCase
{
    use ReadsTrainingRekap;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'admin')->firstOrFail();
        // Rapat 14:20-16:00 sudah selesai; pelatihannya mulai 14:30.
        $this->travelTo(now()->setTime(16, 30));
    }

    public function test_trainer_picks_how_attendance_is_taken_when_creating_a_training(): void
    {
        $account = $this->account();
        $payload = [
            'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(),
            'start_time' => '14:30',
            'end_time' => '16:00',
            'participants' => [User::factory()->staff()->create()->id],
            'has_attendance' => '1',
        ];
        $zoom = [
            'meeting_platform' => 'zoom',
            'meeting_link' => 'https://zoom.us/j/123456789',
            'meeting_monitoring_enabled' => '1',
            'meeting_account_id' => $account->id,
        ];
        $store = route('training.store');

        $this->actingAs($this->admin)->get(route('training.create'))->assertOk()
            ->assertSee('Cara presensi')
            ->assertSee('Peserta mengisi presensi di portal')
            ->assertSee('name="attendance_source"', false)
            ->assertDontSee('Atur syarat hadir')
            ->assertDontSee('name="meeting_max_late_minutes"', false)
            ->assertDontSee('name="meeting_min_minutes"', false)
            ->assertDontSee('name="meeting_camera_rule"', false)
            // Begitu monitoring dinyalakan, presensi dari meeting yang terpilih; foto bukti ada di bawah pilihan portal.
            ->assertSee('data-prefer-meeting="1"', false)
            ->assertSeeInOrder(['id="attendance_source_manual"', 'id="require_attendance_proof"', 'id="attendance_source_meeting"'], false);

        // Isian dari form versi lama tidak lagi menentukan kehadiran.
        $this->post($store, [
            ...$payload, ...$zoom, 'title' => 'Presensi dari Zoom', 'attendance_source' => 'meeting',
            'meeting_max_late_minutes' => '15', 'meeting_min_minutes' => '', 'meeting_camera_rule' => 'not_off_cam',
        ])->assertSessionHasNoErrors();
        $training = Training::where('title', 'Presensi dari Zoom')->sole();
        $this->assertTrue($training->attendanceFromMeeting());
        $this->assertSame([null, null, null], [$training->meeting_max_late_minutes, $training->meeting_min_minutes, $training->meeting_camera_rule]);
        $this->assertNotContains(Training::STEP_ATTENDANCE, $training->portalSteps());

        // Tanpa monitoring tidak ada catatan untuk dijadikan presensi, jadi pilihannya ditolak sebelum pelatihan dibuat.
        $this->post($store, [
            ...$payload, ...$zoom, 'title' => 'Tanpa Monitoring', 'attendance_source' => 'meeting',
            'meeting_monitoring_enabled' => '0', 'meeting_account_id' => '',
        ])->assertSessionHasErrors('attendance_source');
        $this->post($store, [...$payload, 'title' => 'Tatap Muka', 'meeting_platform' => '', 'attendance_source' => 'meeting'])
            ->assertSessionHasErrors('attendance_source');
        $this->assertFalse(Training::whereIn('title', ['Tanpa Monitoring', 'Tatap Muka'])->exists());

        $this->post($store, [...$payload, ...$zoom, 'title' => 'Salah Isi', 'attendance_source' => 'zoom'])
            ->assertSessionHasErrors('attendance_source');

        // Presensi di portal: syarat hadir yang ikut terkirim tidak disimpan, dan peserta tetap punya langkah presensi.
        $this->post($store, [
            ...$payload, ...$zoom, 'title' => 'Presensi di Portal', 'attendance_source' => 'manual',
            'meeting_max_late_minutes' => '15', 'meeting_camera_rule' => 'on_cam', 'require_attendance_proof' => '1',
        ])->assertSessionHasNoErrors();
        $manual = Training::where('title', 'Presensi di Portal')->sole();
        $this->assertFalse($manual->attendanceFromMeeting());
        $this->assertSame([null, null, true], [$manual->meeting_max_late_minutes, $manual->meeting_camera_rule, $manual->require_attendance_proof]);
        $this->assertContains(Training::STEP_ATTENDANCE, $manual->portalSteps());

        // Pelatihan tanpa presensi tidak menyimpan cara presensi.
        $this->post($store, [...$payload, ...$zoom, 'title' => 'Tanpa Presensi', 'has_attendance' => '0', 'attendance_source' => 'meeting'])
            ->assertSessionHasNoErrors();
        $unused = Training::where('title', 'Tanpa Presensi')->sole();
        $this->assertSame([false, Training::ATTENDANCE_MANUAL], [$unused->has_attendance, $unused->attendance_source]);
    }

    public function test_trainer_changes_how_attendance_is_taken_from_the_edit_form(): void
    {
        $training = $this->training(['attendance_source' => 'manual', 'is_attendance_active' => true]);
        $participant = $this->participant($training, 'Ana Tepat');
        $payload = [
            'title' => $training->title,
            'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(),
            'start_time' => '14:30',
            'end_time' => '16:00',
            'status' => 'ongoing',
            'participants' => [$participant->user_id],
        ];
        $update = route('training.update', $training);

        $this->actingAs($this->admin)->get(route('training.edit', $training))->assertOk()
            ->assertSee('Cara presensi')
            ->assertSee('Dari kehadiran di')
            ->assertDontSee('name="meeting_min_minutes"', false);

        // Pindah ke presensi dari meeting: form presensi di portal yang sedang terbuka ikut tertutup.
        $this->put($update, [...$payload, 'attendance_source' => 'meeting', 'meeting_min_minutes' => '45', 'is_attendance_active' => '1'])
            ->assertSessionHasNoErrors();
        $training->refresh();
        $this->assertTrue($training->attendanceFromMeeting());
        $this->assertSame([null, null, false], [$training->meeting_min_minutes, $training->meeting_max_late_minutes, $training->is_attendance_active]);
        $this->get(route('training.edit', $training))->assertOk()->assertDontSee('name="meeting_min_minutes"', false);

        // Form lain yang tidak mengirim cara presensi tidak mengubahnya.
        $this->put($update, $payload)->assertSessionHasNoErrors();
        $this->assertSame(['meeting', null], [$training->refresh()->attendance_source, $training->meeting_min_minutes]);

        // Monitoring dimatikan bersamaan dengan memilih presensi dari meeting pada pelatihan yang masih manual: ditolak.
        $training->update(['attendance_source' => 'manual']);
        $this->put($update, [...$payload, 'attendance_source' => 'meeting', 'meeting_monitoring_enabled' => '0'])
            ->assertSessionHasErrors('attendance_source');
        $this->assertSame('manual', $training->refresh()->attendance_source);
        $this->assertTrue($training->meeting_monitoring_enabled);
        // Rapatnya sudah terekam: catatan itu tetap bisa dijadikan presensi walau monitoring dimatikan.
        $this->monitor($training);
        $this->put($update, [...$payload, 'attendance_source' => 'meeting', 'meeting_monitoring_enabled' => '0'])->assertSessionHasNoErrors();
        $this->assertSame([true, false], [$training->refresh()->attendanceFromMeeting(), $training->meeting_monitoring_enabled]);
        $this->get(route('training.edit', $training))->assertOk()->assertSee('data-has-records="1"', false);

        // Kembali ke presensi di portal: syarat hadir dikosongkan, langkah presensi peserta kembali.
        $training->update(['attendance_source' => 'meeting']);
        $this->put($update, [...$payload, 'attendance_source' => 'manual', 'meeting_min_minutes' => '45'])->assertSessionHasNoErrors();
        $training->refresh();
        $this->assertSame(['manual', null], [$training->attendance_source, $training->meeting_min_minutes]);
        $this->assertContains(Training::STEP_ATTENDANCE, $training->portalSteps());
    }

    public function test_recorded_participants_are_present_even_with_legacy_thresholds(): void
    {
        $training = $this->training(['meeting_max_late_minutes' => 10, 'meeting_min_minutes' => 30, 'meeting_camera_rule' => 'not_off_cam']);
        [$ana, $budi, $cici, $dedi, $eka, $fani, $gita] = array_map(
            fn (string $name) => $this->participant($training, $name),
            ['Ana Tepat', 'Budi Telat', 'Cici Sebentar', 'Dedi Gelap', 'Eka Absen', 'Fani Senyap', 'Gita Separuh'],
        );
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00', true);
        $this->event($monitor, 'join', '2', 'Budi Telat', '14:45:00', true);
        $this->event($monitor, 'join', '3', 'Cici Sebentar', '14:28:00', true);
        $this->event($monitor, 'leave', '3', 'Cici Sebentar', '14:48:00');
        $this->event($monitor, 'join', '4', 'Dedi Gelap', '14:29:00', false);
        // Kamera Fani tidak pernah terekam: syarat kamera tidak menggugurkannya.
        $this->event($monitor, 'join', '6', 'Fani Senyap', '14:30:00');
        $this->event($monitor, 'join', '7', 'Gita Separuh', '14:30:00', true);
        $this->event($monitor, 'camera', '7', 'Gita Separuh', '14:50:00', false);

        $people = MeetingAttendanceReport::people($training, '123456789');
        ksort($people);
        $this->assertSame(
            ['1' => 5700, '2' => 4500, '3' => 1200, '4' => 5460, '6' => 5400, '7' => 5400],
            array_map(fn (array $person) => $person['seconds'], $people),
        );
        $this->assertSame(15, $people['2']['late_minutes']);
        $this->assertNull($people['6']['camera']);
        $this->assertSame(22, $people['7']['camera']['percent']);

        $this->actingAs($this->admin);
        $page = route('training.meeting.show', $training);
        $save = route('training.meeting.attendance', $training);

        // Halaman detail dan Kontrol Sesi mengarahkan ke halaman meeting selama presensi belum direkap.
        $this->get(route('training.show', $training))->assertOk()
            ->assertSee('Presensi 7 peserta belum direkap')
            ->assertSee('Belum direkap')
            ->assertDontSee('Belum absen');
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()
            ->assertSee('Peserta yang tercatat bergabung akan dipilih hadir.')
            ->assertSee($page.'#meeting-rules', false);

        // Usulan tiap peserta tampil bersama dasarnya; presensi yang belum disimpan mengikuti usulan itu.
        $response = $this->get($page)->assertOk()
            ->assertDontSee('Menurut aturan')
            ->assertDontSee('name="meeting_camera_rule"', false)
            ->assertSee('Terlambat 15 menit')
            ->assertSee('20 menit')
            ->assertSee('OFFCAM 70 menit (1 kali)')
            ->assertDontSee('Pakai usulan aturan untuk semua')
            ->assertSeeInOrder(['name="rows['.$budi->id.'][status]"', '<option value="hadir" selected', 'name="rows['.$cici->id.'][status]"'], false);
        $attendance = $response->viewData('attendance');
        $this->assertSame(
            [$ana->id => '1', $budi->id => '2', $cici->id => '3', $dedi->id => '4', $eka->id => null, $fani->id => '6', $gita->id => '7'],
            $attendance['suggested'],
        );
        // Kirim pilihan yang benar-benar dirender untuk setiap peserta.
        $rows = [];
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $xpath = new \DOMXPath($html);
        foreach ($attendance['suggested'] as $participantId => $key) {
            $selected = $xpath->query("//select[@name='rows[{$participantId}][status]']/option[@selected]")->item(0);
            $this->assertNotNull($selected);
            $rows[$participantId] = ['person' => (string) $key, 'status' => $selected->getAttribute('value')];
            $this->assertSame($key === null ? 'tidak_hadir' : 'hadir', $rows[$participantId]['status']);
        }
        $this->post($save, ['rows' => $rows])->assertSessionHas('success', 'Presensi 7 peserta disimpan dari catatan meeting.');

        $saved = fn (TrainingParticipant $participant) => [$participant->refresh()->attendance_status, $participant->attendance_notes];
        $this->assertSame(['hadir', 'Catatan meeting: masuk 14:25 sebagai "Ana Tepat", tepat waktu'], $saved($ana));
        $this->assertSame(['hadir', 'Catatan meeting: masuk 14:45 sebagai "Budi Telat", terlambat 15 menit'], $saved($budi));
        $this->assertSame('hadir', $cici->refresh()->attendance_status);
        $this->assertSame('hadir', $dedi->refresh()->attendance_status);
        $this->assertSame(['tidak_hadir', 'Catatan meeting: tidak tercatat di Zoom'], $saved($eka));
        $this->assertSame(['hadir', 'hadir'], [$fani->refresh()->attendance_status, $gita->refresh()->attendance_status]);
        // Dasar keputusannya ikut tersimpan, untuk rekap.
        $this->assertSame([
            'first_at' => now()->setTime(14, 45)->toDateTimeString(),
            'on_time' => false,
            'late_minutes' => 15,
            'seconds' => 4500,
            'camera_status' => 'on_cam',
            'camera_percent' => 100,
            'camera_off_seconds' => 0,
            'camera_off_count' => 0,
        ], $budi->attendance_details);
        $this->assertSame('14:45', $budi->attended_at->format('H:i'));
        $this->assertNull($eka->attendance_details);
        // Daftar peserta menyebut alasan tiap status dan kamera yang terekam, tanpa perlu membuka rincian peserta.
        $this->get(route('training.show', $training))->assertOk()
            ->assertDontSee('belum direkap. Presensi pelatihan ini')
            ->assertSee('<th data-col="presensi_keterangan"', false)
            ->assertSee('terlambat 15 menit')
            ->assertSee('Catatan meeting: tidak tercatat di Zoom')
            // Belum ada rekap kamera: kolom Kamera memakai kamera yang terekam saat presensinya disimpan.
            ->assertSee('class="training-camera is-off_cam"><i class="fas fa-video mr-1" aria-hidden="true"></i>OFFCAM 90 menit (1 kali)', false)
            ->assertSee('class="training-camera is-partial"><i class="fas fa-video mr-1" aria-hidden="true"></i>OFFCAM 70 menit (1 kali)', false);
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()
            ->assertSee('Presensi sudah direkap: 6 hadir, 1 tidak hadir.')
            ->assertSee('Lihat Presensi');

        // Koreksi manual oleh pelatih tetap tersedia.
        $this->post($save, ['rows' => [
            $dedi->id => ['person' => '4', 'status' => 'hadir'],
            $ana->id => ['person' => '1', 'status' => 'tidak_hadir'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame('hadir', $dedi->refresh()->attendance_status);
        $this->assertSame(['tidak_hadir', 'Catatan meeting: masuk 14:25 sebagai "Ana Tepat", tepat waktu; ditandai tidak hadir oleh pelatih'], $saved($ana));
        $export = $this->rekapSummaryRows($training);
        $this->assertSame('OFFCAM 90 menit (1 kali)', $export['Dedi Gelap']['Keterangan']);
        $this->assertSame('Tidak Hadir', $export['Ana Tepat']['Kehadiran']);

        // Pengaturan lama tidak lagi berlaku, meski masih dikirim oleh tab lama.
        $this->patch(route('training.meeting.rules', $training), [
            'attendance_source' => 'meeting', 'meeting_max_late_minutes' => '10', 'meeting_min_minutes' => '30', 'meeting_camera_rule' => 'on_cam',
        ])->assertSessionHasNoErrors();
        $this->assertSame('hadir', $gita->refresh()->attendance_status);
        $this->assertSame('not_off_cam', $training->refresh()->meeting_camera_rule);
        $this->get($page)->assertDontSee('Tidak hadir: Tidak Full On Cam');
    }

    public function test_meeting_attendance_needs_monitoring_or_existing_records(): void
    {
        $training = $this->training(['attendance_source' => 'manual', 'meeting_monitoring_enabled' => false, 'meeting_account_id' => null]);
        $rules = route('training.meeting.rules', $training);
        $this->actingAs($this->admin);

        // Tanpa monitoring dan tanpa catatan: tidak ada yang bisa dijadikan presensi.
        $this->patch($rules, ['attendance_source' => 'meeting'])->assertSessionHasErrors('attendance_source');
        $this->assertSame('manual', $training->refresh()->attendance_source);
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()->assertDontSee('Ubah Cara Presensi');

        // Monitoring pernah merekam rapatnya: catatan itu tetap bisa dijadikan presensi walau monitoring kini mati.
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00');
        $ana = $this->participant($training, 'Ana Tepat');
        $this->patch($rules, ['attendance_source' => 'meeting'])->assertSessionHasNoErrors();
        $this->assertTrue($training->refresh()->attendanceFromMeeting());
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()->assertSee('kehadiran baru tidak terekam');
        $this->post(route('training.meeting.attendance', $training), ['rows' => [$ana->id => ['person' => '1', 'status' => 'hadir']]])
            ->assertSessionHasNoErrors();
        $this->assertSame('hadir', $ana->refresh()->attendance_status);

        // Monitoring aktif pada presensi manual: Kontrol Sesi menawarkan presensi dari meeting.
        $training->update(['attendance_source' => 'manual', 'meeting_monitoring_enabled' => true, 'meeting_account_id' => $this->account()->id]);
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()
            ->assertSee('Ubah Cara Presensi')
            ->assertSee(route('training.meeting.show', $training).'#meeting-rules', false);
    }

    public function test_camera_report_counts_only_elapsed_off_time_inside_the_camera_window(): void
    {
        $training = $this->training(['meeting_camera_from' => '14:40', 'meeting_camera_until' => '15:00']);
        $monitor = $this->monitor($training);
        foreach ([
            ['join', '14:30:00', false],
            ['camera', '14:40:00', true],
            ['camera', '14:41:00', false],
            ['camera', '14:41:03', false],
            ['camera', '14:41:12', true],
            ['camera', '14:59:54', false],
            ['camera', '15:01:00', true],
        ] as [$type, $time, $on]) {
            $this->event($monitor, $type, '1', 'Ana Tepat', $time, $on);
        }

        $camera = MeetingAttendanceReport::people($training, '123456789')['1']['camera'];
        $this->assertSame('OFFCAM 18 detik (2 kali)', $camera['label']);
    }

    public function test_recap_export_shows_the_basis_of_meeting_attendance(): void
    {
        $training = $this->training(['meeting_max_late_minutes' => 10]);
        $ana = $this->participant($training, 'Ana Tepat');
        $budi = $this->participant($training, 'Budi Telat');
        $eka = $this->participant($training, 'Eka Absen');
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'ANA TEPAT (HP)', '14:25:00', true);
        $this->event($monitor, 'join', '2', 'Budi Telat', '14:45:00', false);

        // Sebelum direkap: kolomnya sudah kolom meeting, isinya masih kosong.
        $rows = $this->rekapRows($training);
        $this->assertSame(
            ['Status Kehadiran', ...TrainingStepColumns::MEETING_ATTENDANCE_HEADINGS],
            array_values(array_diff(array_keys($rows['Ana Tepat']), ['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'No WhatsApp'])),
        );
        $this->assertSame(['Belum Direkap', '-', '-', '-', '-', '-'], array_slice(array_values($rows['Ana Tepat']), 5));
        $summary = $this->rekapSummaryRows($training->fresh());
        $this->assertSame(['Belum Direkap', '-'], [$summary['Ana Tepat']['Kehadiran'], $summary['Ana Tepat']['Keterangan']]);

        $this->actingAs($this->admin)->post(route('training.meeting.attendance', $training), ['rows' => [
            $ana->id => ['person' => '1', 'status' => 'hadir'],
            $budi->id => ['person' => '2', 'status' => 'hadir'],
            $eka->id => ['person' => '', 'status' => 'tidak_hadir'],
        ]])->assertSessionHasNoErrors();

        $rows = $this->rekapRows($training);
        $date = now()->format('d-m-Y');
        $this->assertSame([
            'Status Kehadiran' => 'Hadir',
            'Jam Masuk Meeting' => $date.' 14:25',
            'Ketepatan Waktu' => 'Tepat waktu',
            'Lama di Meeting (menit)' => 95,
            'Kamera' => 'ONCAM',
            'Nama di Meeting' => 'ANA TEPAT (HP)',
        ], array_slice($rows['Ana Tepat'], 5));
        $this->assertSame([
            'Status Kehadiran' => 'Hadir',
            'Jam Masuk Meeting' => $date.' 14:45',
            'Ketepatan Waktu' => 'Terlambat 15 menit',
            'Lama di Meeting (menit)' => 75,
            'Kamera' => 'OFFCAM sepanjang sesi (75 menit)',
            'Nama di Meeting' => 'Budi Telat',
        ], array_slice($rows['Budi Telat'], 5));
        $this->assertSame(['Tidak Hadir', '-', '-', '-', '-', '-'], array_slice(array_values($rows['Eka Absen']), 5));

        // Ringkasan peserta hanya memakai satu kolom keterangan.
        $summary = $this->rekapSummaryRows($training->fresh());
        $brief = fn (string $name) => [$summary[$name]['Kehadiran'], $summary[$name]['Keterangan']];
        $this->assertSame(['Hadir', 'ONCAM'], $brief('Ana Tepat'));
        $this->assertSame(['Hadir', 'Terlambat 15 menit - OFFCAM sepanjang sesi (75 menit)'], $brief('Budi Telat'));
        $this->assertSame(['Tidak Hadir', '-'], $brief('Eka Absen'));

        // Rekap kamera yang disimpan pelatih belakangan menggantikan kamera yang terekam saat presensi disimpan.
        $budi->update(['camera_status' => 'partial', 'camera_on_percent' => 40]);
        $this->assertSame('TIDAK FULL ONCAM', $this->rekapRows($training)['Budi Telat']['Kamera']);
        $this->assertSame('Terlambat 15 menit - TIDAK FULL ONCAM', $this->rekapSummaryRows($training->fresh())['Budi Telat']['Keterangan']);

        // Presensi di portal tetap memakai kolom bukti.
        $training->update(['attendance_source' => 'manual']);
        $headings = array_keys($this->rekapRows($training)['Budi Telat']);
        $this->assertSame(['Status Kehadiran', 'Waktu Absen', 'Bukti Screenshot'], array_slice($headings, 5));
        $this->assertSame('Hadir (TIDAK FULL ONCAM)', $this->rekapRows($training)['Budi Telat']['Status Kehadiran']);

        // Presensi yang direset kembali belum direkap, tanpa sisa pasangan dari meeting.
        $training->update(['attendance_source' => 'meeting']);
        $this->post(route('training.reset-attendance', [$training, $ana]))->assertSessionHas('success');
        $this->assertSame(
            ['pending', null, null, null, null],
            [$ana->refresh()->attendance_status, $ana->attendance_notes, $ana->attendance_details, $ana->attendance_meeting_name, $ana->attendance_meeting_code],
        );
    }

    public function test_camera_recap_never_changes_meeting_or_portal_attendance(): void
    {
        $training = $this->training(['meeting_camera_rule' => 'not_off_cam']);
        $ana = $this->participant($training, 'Ana Tepat');
        $ana->update(['attendance_status' => 'hadir', 'attended_at' => now()]);
        $offCam = fn (TrainingParticipant ...$participants) => [
            'items' => array_map(fn (TrainingParticipant $participant) => ['participant_id' => $participant->id, 'camera_status' => 'off_cam', 'camera_on_percent' => 0], $participants),
            'mark_off_cam_as_tidak_hadir' => true,
        ];
        $save = route('training.camera-status.save', $training);
        $this->actingAs($this->admin);

        // Presensi dari meeting: rekap kamera hanya rekap.
        $this->get(route('training.show', $training))->assertOk()
            ->assertSee('Rekap kamera tidak mengubah presensi')
            ->assertDontSee('id="checkMarkTidakHadir"', false);
        $this->postJson($save, $offCam($ana))->assertOk()->assertJsonPath('replaced_hadir', 0);
        $this->assertSame(['hadir', 'off_cam', null], [$ana->refresh()->attendance_status, $ana->camera_status->value, $ana->attendance_notes]);

        // Tab lama yang masih mengirim opsi kamera tidak boleh mengganti presensi portal.
        $training->update(['attendance_source' => 'manual']);
        $budi = $this->participant($training, 'Budi Telat');
        $cici = $this->participant($training, 'Cici Sebentar');
        $cici->update(['attendance_status' => 'hadir', 'attended_at' => now(), 'attendance_notes' => 'Kamera rusak, sudah lapor']);
        $this->get(route('training.show', $training))->assertOk()->assertDontSee('id="checkMarkTidakHadir"', false);
        $this->postJson($save, $offCam($ana, $budi, $cici))->assertOk()->assertJsonPath('replaced_hadir', 0);
        $this->assertSame(['hadir', null], [$ana->refresh()->attendance_status, $ana->attendance_notes]);
        $this->assertSame(['pending', null], [$budi->refresh()->attendance_status, $budi->attendance_notes]);
        $this->assertSame(['hadir', 'Kamera rusak, sudah lapor'], [$cici->refresh()->attendance_status, $cici->attendance_notes]);
        $this->assertArrayNotHasKey('Keterangan Presensi', $this->rekapRows($training)['Ana Tepat']);
    }

    public function test_system_written_notes_follow_the_latest_decision_and_personal_reasons_stay(): void
    {
        $training = $this->training();
        $ana = $this->participant($training, 'Ana Tepat');
        $budi = $this->participant($training, 'Budi Telat');
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00');
        $this->event($monitor, 'join', '2', 'Budi Telat', '14:45:00');
        $this->actingAs($this->admin);
        $save = route('training.meeting.attendance', $training);
        $rows = ['rows' => [$ana->id => ['person' => '1', 'status' => 'hadir'], $budi->id => ['person' => '2', 'status' => 'hadir']]];
        $saved = fn (TrainingParticipant $participant) => [$participant->refresh()->attendance_status, $participant->attendance_notes];

        $this->post($save, $rows)->assertSessionHasNoErrors();
        $meetingNote = 'Catatan meeting: masuk 14:25 sebagai "Ana Tepat", tepat waktu';
        $this->assertSame(['hadir', $meetingNote], $saved($ana));

        // Pelatih mengubah presensi lewat daftar peserta tanpa menulis alasan: catatan meeting yang lama tidak lagi
        // menjelaskan presensinya, jadi diganti.
        $this->post(route('training.update-attendance', [$training, $ana]), ['attendance_status' => 'tidak_hadir', 'attendance_notes' => $meetingNote])
            ->assertSessionHas('success');
        $this->assertSame(['tidak_hadir', TrainingParticipant::MANUAL_NOTE], $saved($ana));
        // Dengan alasan sendiri, alasan itu yang disimpan.
        $this->post(route('training.update-attendance', [$training, $budi]), ['attendance_status' => 'tidak_hadir', 'attendance_notes' => 'Izin pulang lebih awal'])
            ->assertSessionHas('success');
        $this->assertSame(['tidak_hadir', 'Izin pulang lebih awal'], $saved($budi));

        // Disimpan ulang dari meeting: catatan sistem mengikuti keputusan terbaru, alasan pelatih tidak ditimpa.
        $this->post($save, $rows)->assertSessionHasNoErrors();
        $this->assertSame(['hadir', $meetingNote], $saved($ana));
        $this->assertSame(['hadir', 'Izin pulang lebih awal'], $saved($budi));

        // Catatan dari rekap kamera (saat presensinya masih di portal) juga diganti begitu presensi disimpan dari meeting.
        $ana->update(['attendance_status' => 'tidak_hadir', 'attendance_notes' => TrainingParticipant::CAMERA_NOTE_PREFIX.'Full Off Cam, ditandai tidak hadir']);
        $this->post($save, ['rows' => [$ana->id => ['person' => '1', 'status' => 'hadir']]])->assertSessionHasNoErrors();
        $this->assertSame(['hadir', $meetingNote], $saved($ana));

        // Mengembalikan ke belum direkap lewat daftar peserta menghapus catatan sistem dan pasangan meetingnya.
        $this->post(route('training.update-attendance', [$training, $ana]), ['attendance_status' => 'pending', 'attendance_notes' => $meetingNote])
            ->assertSessionHas('success');
        $this->assertSame(['pending', null, null, null], [...$saved($ana), $ana->attendance_details, $ana->attendance_meeting_name]);

        // Ringkasan per peserta menampilkan lama tiap orang di meeting.
        $this->get(route('training.meeting.show', [$training, 'tampilan' => 'peserta']))->assertOk()
            ->assertSee('Lama di meeting')->assertSee('95 menit')->assertSee('75 menit');
    }

    public function test_participants_are_told_attendance_comes_from_the_meeting(): void
    {
        $training = $this->training(['meeting_min_minutes' => 30]);
        $ana = $this->participant($training, 'Ana Tepat');
        $cici = $this->participant($training, 'Cici Sebentar');
        $eka = $this->participant($training, 'Eka Absen');
        $portal = '/training/portal/'.$ana->token;

        $this->get($portal)->assertOk()
            ->assertSee('Presensi dicatat dari kehadiran Anda di Zoom')
            ->assertSee('Ana Tepat')
            ->assertDontSee('Dihitung hadir bila')
            ->assertDontSee('id="attendanceCard"', false)
            ->assertDontSee('Presensi Anda:');
        // Kiriman presensi lama (mis. tab yang masih terbuka) ditolak dengan penjelasan.
        $this->post($portal.'/attendance', ['status' => 'hadir'])->assertSessionHas('warning');
        $this->assertStringContainsString('dicatat dari kehadiran Anda di Zoom', session('warning'));
        $this->assertSame('pending', $ana->refresh()->attendance_status);
        $this->getJson($portal.'/status')->assertOk()->assertJsonPath('attendance_status', 'pending')->assertJsonPath('is_attendance_active', false);
        // Undangan tidak menyuruh peserta konfirmasi kehadiran, dan meminta nama di meeting yang bisa dikenali.
        $invitation = WhatsAppService::buildInvitationMessage($training, $ana);
        $this->assertStringContainsString('Presensi dicatat dari kehadiran Anda di Zoom, tanpa perlu mengisi apa pun. Pakai nama lengkap Anda sebagai nama di Zoom', $invitation);
        $this->assertStringContainsString('Untuk melihat rincian pelatihan, silakan buka tautan berikut:', $invitation);
        $this->assertStringNotContainsString('konfirmasi kehadiran', $invitation);

        // Setelah pelatih menyimpan presensinya, peserta melihat hasilnya.
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00');
        $this->event($monitor, 'join', '3', 'Cici Sebentar', '14:28:00');
        $this->event($monitor, 'leave', '3', 'Cici Sebentar', '14:48:00');
        $this->actingAs($this->admin)->post(route('training.meeting.attendance', $training), ['rows' => [
            $ana->id => ['person' => '1', 'status' => 'hadir'],
            $cici->id => ['person' => '3', 'status' => 'hadir'],
            $eka->id => ['person' => '', 'status' => 'tidak_hadir'],
        ]])->assertSessionHasNoErrors();
        $this->get($portal)->assertOk()->assertSee('Presensi Anda:')->assertSee('Hadir')->assertDontSee('Tidak hadir');
        $this->getJson($portal.'/status')->assertJsonPath('attendance_status', 'hadir');
        // Yang dihitung tidak hadir melihat alasannya, tanpa perlu bertanya ke pemateri.
        $this->get('/training/portal/'.$cici->token)->assertOk()
            ->assertSeeInOrder(['Presensi Anda:', 'Hadir']);
        $this->get('/training/portal/'.$eka->token)->assertOk()
            ->assertSeeInOrder(['Presensi Anda:', 'Tidak hadir', '(tidak tercatat di Zoom)']);

        // Presensi di portal: tidak ada keterangan itu, langkah presensinya kembali.
        $training->update(['attendance_source' => 'manual']);
        $this->get($portal)->assertOk()->assertDontSee('Presensi dicatat dari kehadiran Anda')->assertSee('id="attendanceCard"', false);
        $invitation = WhatsAppService::buildInvitationMessage($training->refresh(), $ana);
        $this->assertStringContainsString('Untuk melakukan konfirmasi kehadiran, silakan', $invitation);
        $this->assertStringNotContainsString('Presensi dicatat dari kehadiran Anda', $invitation);
    }

    public function test_meeting_attendance_is_not_final_while_monitoring_is_still_running(): void
    {
        // Pukul 15:00 sesi masih berjalan dan monitoring masih merekam.
        $this->travelTo(now()->setTime(15, 0));
        $training = $this->training(['meeting_max_late_minutes' => 10, 'meeting_min_minutes' => 60, 'meeting_camera_rule' => 'not_off_cam']);
        [$ana, $budi, $dedi, $eka] = array_map(
            fn (string $name) => $this->participant($training, $name),
            ['Ana Tepat', 'Budi Telat', 'Dedi Gelap', 'Eka Absen'],
        );
        $monitor = $this->monitor($training);
        $monitor->update(['last_seen_at' => now(), 'ended_at' => null]);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00', true);
        $this->event($monitor, 'join', '2', 'Budi Telat', '14:45:00', true);
        $this->event($monitor, 'join', '4', 'Dedi Gelap', '14:29:00', false);

        $this->assertTrue(MeetingAttendanceReport::isLive($training, '123456789'));
        $people = MeetingAttendanceReport::people($training, '123456789');
        $this->assertSame(35 * 60, $people['1']['seconds']);
        $this->assertSame(15, $people['2']['late_minutes']);
        $this->assertSame(0, $people['4']['camera']['percent']);

        $this->actingAs($this->admin);
        $page = route('training.meeting.show', $training);
        $save = route('training.meeting.attendance', $training);
        $rows = [
            $ana->id => ['person' => '1', 'status' => 'hadir'],
            $budi->id => ['person' => '2', 'status' => 'hadir'],
            $dedi->id => ['person' => '4', 'status' => 'hadir'],
            $eka->id => ['person' => '', 'status' => 'tidak_hadir'],
        ];

        $this->get($page)->assertOk()
            ->assertSee('data-attendance-state data-live="1"', false)
            ->assertSee('Monitoring masih berjalan.')
            ->assertSee('35 menit')
            ->assertSee('Terlambat 15 menit')
            ->assertSee('Belum tercatat di meeting')
            ->assertDontSee('Tidak hadir: tidak tercatat di meeting')
            ->assertDontSee('Tidak hadir: hanya')
            ->assertSee('Bisa disimpan setelah monitoring selesai')
            ->assertSee('class="btn btn-primary" disabled>Simpan Presensi', false);

        // Isi kartunya bisa dimuat ulang sendiri (tanpa kerangka halaman) selama monitoring berjalan.
        $fragment = $this->get(route('training.meeting.attendance.index', $training))->assertOk()
            ->assertSee('data-attendance-state data-live="1"', false)
            ->assertSee('35 menit')
            ->assertDontSee('<html', false);
        $this->assertStringContainsString('no-store', (string) $fragment->headers->get('Cache-Control'));

        // Presensi belum bisa disimpan: yang tersimpan nanti harus catatan akhirnya.
        $this->post($save, ['rows' => $rows])->assertSessionHasErrors('rows');
        $this->assertStringContainsString('Monitoring masih berjalan', session('errors')->first('rows'));
        $this->assertSame(['pending', null], [$ana->refresh()->attendance_status, $ana->attendance_notes]);

        // Halaman ditutup tanpa menekan Selesai Monitoring: setelah tidak ada kabar, catatannya dianggap berhenti.
        $this->travelTo(now()->addSeconds(TrainingMeetingMonitor::IDLE_SECONDS + 1));
        $this->assertFalse(MeetingAttendanceReport::isLive($training, '123456789'));

        // Monitoring selesai pukul 16:00: usulannya final dan presensi bisa disimpan.
        $this->travelTo(now()->setTime(16, 5));
        $monitor->update(['last_seen_at' => now()->setTime(16, 0), 'ended_at' => now()->setTime(16, 0)]);
        $this->get($page)->assertOk()
            ->assertSee('data-attendance-state data-live="0"', false)
            ->assertDontSee('Monitoring masih berjalan.')
            ->assertDontSee('Belum final')
            ->assertSee('Tidak tercatat di meeting')
            ->assertSee('Simpan Presensi')
            ->assertDontSee('disabled>Simpan Presensi', false);
        $this->followingRedirects()->post($save, ['rows' => $rows])->assertOk()
            ->assertSee('Presensi tersimpan:')
            ->assertSee('3 hadir, 1 tidak hadir.');
        $this->assertSame('hadir', $ana->refresh()->attendance_status);
        // Pesan itu hanya tampil sekali, tepat setelah menyimpan.
        $this->get($page)->assertOk()->assertDontSee('Presensi tersimpan:');

        // Presensi yang diisi peserta di portal tidak punya kartu ini.
        $training->update(['attendance_source' => 'manual']);
        $this->get(route('training.meeting.attendance.index', $training))->assertNotFound();
    }

    public function test_trainer_is_guided_to_record_the_meeting_before_attendance_can_be_saved(): void
    {
        $training = $this->training();
        $ana = $this->participant($training, 'Ana Tepat');
        $budi = $this->participant($training, 'Budi Telat');
        $this->actingAs($this->admin);
        $page = route('training.meeting.show', $training);
        $controls = route('training.show', [$training, 'bagian' => 'kontrol-sesi']);

        // Belum ada rapat yang terekam: tidak ada yang bisa disimpan, yang ditunjukkan adalah langkah berikutnya.
        $this->get($page)->assertOk()
            ->assertSee('Belum ada catatan kehadiran dari Zoom')
            ->assertSee('Mulai Monitoring')
            ->assertSee('Atur Presensi Manual')
            ->assertDontSee('data-meeting-attendance', false)
            ->assertDontSee('Tidak hadir: tidak tercatat di meeting');
        $this->get(route('training.show', $training))->assertOk()
            ->assertDontSee('belum direkap. Presensi pelatihan ini')
            ->assertSee('jalankan monitoring supaya kehadirannya terekam')
            ->assertSee('Buka Monitoring');
        $this->get($controls)->assertOk()
            ->assertSee('Presensi dari Zoom')
            ->assertSee('Belum ada catatan kehadiran. Saat sesi dimulai, buka halaman meeting dan klik Mulai Monitoring sebelum peserta masuk.')
            ->assertSee('Buka Monitoring')
            ->assertDontSee('peserta belum direkap. Setelah sesi selesai');

        // Rapatnya terekam: Kontrol Sesi dan daftar peserta mengarahkan untuk memeriksa lalu menyimpan.
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Ana Tepat', '14:25:00');
        $this->event($monitor, 'join', '9', 'Tamu Vendor', '14:31:00');
        $this->get($controls)->assertOk()
            ->assertSee('2 peserta belum direkap. Setelah sesi selesai, periksa pasangan namanya lalu simpan.')
            ->assertSee('Periksa & Simpan Presensi')
            ->assertSee($page.'#meeting-attendance', false);
        $this->get(route('training.show', $training))->assertOk()->assertSee('Presensi 2 peserta belum direkap');

        // Nama di rapat yang tidak dipasangkan dengan peserta mana pun disebut, supaya tidak ada peserta yang terlewat.
        $response = $this->get($page)->assertOk()
            ->assertSee('data-meeting-attendance', false)
            ->assertSee('nama di meeting belum dipasangkan dengan peserta')
            ->assertSee('Tamu Vendor');
        $attendance = $response->viewData('attendance');
        $this->assertSame(['Tamu Vendor'], $attendance['unpaired']);
        $this->assertSame([$ana->id => '1', $budi->id => null], $attendance['suggested']);

        // Tautan rapat diganti setelah sesi: rapat baru belum punya catatan, dan halamannya menunjuk rapat yang terekam.
        $training->update(['meeting_link' => 'https://zoom.us/j/555000111']);
        $this->get($page)->assertOk()
            ->assertSee('Belum ada catatan kehadiran dari Zoom')
            ->assertSee('Catatan kehadiran pelatihan ini ada di rapat')
            ->assertSee(route('training.meeting.show', [$training, 'meeting' => '123456789']).'#meeting-attendance', false)
            ->assertDontSee('data-meeting-attendance', false);
        $this->get(route('training.meeting.show', [$training, 'meeting' => '123456789']))->assertOk()
            ->assertSee('data-meeting-attendance', false)
            ->assertDontSee('Catatan kehadiran pelatihan ini ada di rapat');
    }

    public function test_zoom_monitoring_to_recap_with_reconnection_and_name_review(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setTime(14, 0));
        $names = ['Ana Putri', 'Budi Utama', 'Citra Sari', 'Dedi Wijaya', 'Eka Lestari',
            'Fajar Hadi', 'Gita Dewi', 'Hana Sinta', 'Indra Jaya', 'Joko Santoso'];
        $users = collect($names)->map(fn ($name) => User::factory()->staff()->create(['nama_lengkap' => $name]));
        $this->actingAs($this->admin)->get(route('training.index'))->assertOk()->assertSee('Jadwal Pelatihan');
        $this->get(route('training.create'))->assertOk()->assertSee('attendance_source_meeting');
        $created = $this->post(route('training.store'), [
            'title' => 'Simulasi Zoom SDK', 'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(), 'start_time' => '14:30', 'end_time' => '16:00',
            'participants' => $users->pluck('id')->all(),
            'meeting_platform' => 'zoom', 'meeting_link' => 'https://zoom.us/j/123456789',
            'meeting_monitoring_enabled' => '1', 'meeting_account_id' => $this->account()->id,
            'has_attendance' => '1', 'attendance_source' => 'meeting',
            'quiz' => ['pretest' => '1', 'posttest' => '1'], 'has_evaluation' => '1',
        ])->assertSessionHasNoErrors();
        $training = Training::where('title', 'Simulasi Zoom SDK')->sole();
        $created->assertRedirect(route('training.questions.index', $training));
        $this->assertTrue($training->attendanceFromMeeting());
        $this->assertNotContains(Training::STEP_ATTENDANCE, $training->portalSteps());
        $this->get(route('training.index'))->assertOk()->assertSee($training->title);
        $this->post(route('training.questions.store', $training), [
            'type' => 'multiple_choice', 'question' => 'Kapan monitoring dimulai?',
            'option_a' => 'Sebelum sesi', 'option_b' => 'Sesudah sesi', 'correct_answer' => 'a',
        ])->assertSessionHasNoErrors();
        $question = $training->questions()->sole();
        $registered = $training->participants()->with('user')->get()->keyBy('user.nama_lengkap');
        $participants = $registered->pluck('id', 'user.nama_lengkap');
        $this->assertCount(10, $participants);
        $portal = '/training/portal/'.$registered['Ana Putri']->token;
        $this->get($portal)->assertOk()->assertSee('Presensi dicatat dari kehadiran Anda di Zoom')
            ->assertDontSee('id="attendanceCard"', false);
        $this->getJson($portal.'/status')->assertJsonPath('is_attendance_active', false);
        $this->travelTo(now()->setTime(14, 20));
        $this->post(route('training.status', $training), ['status' => 'ongoing'])->assertSessionHas('success');
        $meeting = route('training.meeting.show', $training);
        $this->get($meeting)->assertOk()->assertSee('Mulai Monitoring');
        $join = $this->postJson(route('training.meeting.join', $training))->assertOk()->json();
        $id = (string) Str::uuid();
        $this->postJson(route('training.meeting.monitors.start', $training), [
            'id' => $id, 'meeting_code' => $join['meetingCode'], 'account_revision' => $join['accountRevision'],
        ])->assertOk();
        $sync = route('training.meeting.monitors.sync', [$training, $id]);
        $save = route('training.meeting.attendance', $training);
        $events = [
            '14:25' => [[1, 'join', true]],
            '14:30' => [[3, 'join', true], [4, 'join', false], [5, 'join', null], [6, 'join', true],
                [7, 'join', false], [8, 'join', true]],
            '14:40' => [[9, 'join', true]],
            '14:45' => [[2, 'join', true], [8, 'camera', false]],
            '14:46' => [[8, 'camera', false]],
            '14:47' => [[8, 'camera', true]],
            '14:55' => [[6, 'camera', false]],
            '14:50' => [[3, 'leave', null], [7, 'camera', true]],
            '15:00' => [[6, 'leave', null]],
            '15:10' => [[16, 'join', false], [7, 'camera', false], [8, 'camera', false]],
            '15:13' => [[8, 'camera', true]],
            '15:15' => [[16, 'camera', true]],
            '15:20' => [[8, 'camera', false]],
            '15:25' => [[8, 'camera', true]],
            '15:40' => [[9, 'leave', null]],
        ];
        // Kirim detak monitoring tiap 30 detik, seperti sinkronisasi klien saat tidak ada perubahan.
        while (true) {
            $batch = now()->second === 0 ? ($events[now()->format('H:i')] ?? []) : [];
            $payload = [];
            foreach ($batch as [$key, $type, $camera]) {
                $payload[] = [
                    'id' => (string) Str::uuid(), 'type' => $type, 'observed_at' => now()->utc()->toISOString(),
                    'participant_key' => (string) $key, 'camera_on' => $camera,
                    'name' => $key === 8 ? 'Galaxy A55' : $names[($key === 16 ? 6 : $key) - 1],
                ];
            }
            $this->postJson($sync, ['events' => $payload])->assertNoContent();
            if (now()->format('H:i:s') === '14:30:00') {
                $this->post(route('training.toggle-pretest', $training), ['open' => '1', 'close_mode' => 'minutes', 'close_minutes' => '10'])
                    ->assertSessionHas('success');
                $this->post($portal.'/pretest', ['answers' => [$question->id => 'b']])->assertRedirect($portal.'/pretest/result');
            }
            if (now()->format('H:i:s') === '15:45:00') {
                $this->post(route('training.toggle-evaluation-access', $training), ['open' => '1'])->assertSessionHas('success');
                $answers = $training->evaluationQuestions()->get()
                    ->mapWithKeys(fn ($item) => [$item->id => $item->isScale() ? 5 : 'Materi jelas.'])->all();
                $this->assertNotEmpty($answers);
                $this->post($portal.'/evaluation', ['answers' => $answers])->assertSessionHas('success');
                $this->post(route('training.toggle-quiz', $training), ['open' => '1'])->assertSessionHas('success');
                $this->post($portal.'/quiz', ['answers' => [$question->id => 'a']])->assertRedirect($portal.'/result');
            }
            if (now()->format('H:i:s') === '15:00:00') {
                $this->post($save, ['rows' => [$participants['Ana Putri'] => ['person' => '1', 'status' => 'hadir']]])
                    ->assertSessionHasErrors('rows');
                $this->assertSame(['Belum Direkap'], array_values(array_unique(array_column($this->rekapRows($training), 'Status Kehadiran'))));
            }
            if (now()->format('H:i:s') === '16:00:00') {
                break;
            }
            $this->travel(30)->seconds();
        }
        $this->postJson(route('training.meeting.monitors.end', [$training, $id]))->assertNoContent();
        $this->get($meeting)->assertOk()->assertSee('Galaxy A55')->assertSee('Simpan Presensi');
        $report = MeetingAttendanceReport::forMeeting($training, '123456789');
        $this->assertSame(['Galaxy A55'], $report['unpaired']);
        $this->assertNull($report['suggested'][$participants['Hana Sinta']]);
        $this->assertNull($report['suggested'][$participants['Joko Santoso']]);
        $rows = [];
        foreach ($participants as $name => $participantId) {
            $key = $name === 'Hana Sinta' ? '8' : $report['suggested'][$participantId];
            $rows[$participantId] = ['person' => $key];
        }
        $this->post($save, ['rows' => $rows])->assertSessionHasNoErrors()->assertSessionHas('attendance_saved', 10);
        $this->getJson($portal.'/status')->assertJsonPath('attendance_status', 'hadir');
        $this->get('/training/portal/'.$registered['Citra Sari']->token)->assertOk()->assertSeeInOrder(['Presensi Anda:', 'Hadir']);
        $this->getJson(route('training.live-stats', $training))->assertOk()
            ->assertJson(['attended' => 9, 'pretestSubmitted' => 1, 'quizSubmitted' => 1, 'avgScore' => 100]);
        $this->post(route('training.status', $training), ['status' => 'completed'])->assertSessionHas('success');
        $this->get(route('training.show', $training))->assertOk()->assertSee('Ana Putri');
        $this->post(route('training.export', $training))->assertSessionHas('info');
        $notification = $this->admin->notifications()->get()->sole(fn ($item) => ($item->data['kind'] ?? '') === 'training-export');
        $url = route('notifications.download', $notification->id);
        $this->get(route('notifications.index'))->assertOk()->assertSee($url);
        $response = $this->get($url)->assertOk()->assertDownload($notification->data['download_name']);
        $path = Storage::disk('local')->path($notification->data['download_path']);
        $this->assertSame(file_get_contents($path), $response->streamedContent());
        $details = $this->rekapRows($training);
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('Presensi');
        $this->assertSame(['Hasil Keseluruhan', 'Hasil Pretest', 'Presensi', 'Evaluasi', 'Hasil Posttest'], $book->getSheetNames());
        $summary = $book->getSheetByName('Hasil Keseluruhan');
        $summaryTable = $summary->toArray(formatData: false);
        $ana = array_combine($summaryTable[$this->rekapHeadingRow($summary) - 1], collect($summaryTable)->sole(fn ($row) => $row[2] === 'Ana Putri'));
        $this->assertSame(['Hadir', 0.0, 100.0], [$ana['Kehadiran'], $ana['Nilai Pretest (0-100)'], $ana['Nilai Posttest (0-100)']]);
        foreach (['Pretest' => 0.0, 'Posttest' => 100.0] as $phase => $score) {
            $scores = $book->getSheetByName('Hasil '.$phase);
            $data = $scores->toArray(formatData: false);
            $result = array_combine($data[$this->rekapHeadingRow($scores) - 1], collect($data)->sole(fn ($row) => $row[2] === 'Ana Putri'));
            $this->assertSame($score, $result['Nilai '.$phase.' (0-100)']);
        }
        $evaluation = $book->getSheetByName('Evaluasi')->toArray();
        $this->assertSame('Ana Putri', $evaluation[1][2]);
        $this->assertContains('Materi jelas.', $evaluation[1]);
        $table = $sheet->toArray(formatData: false);
        $header = $this->rekapHeadingRow($sheet);
        $saved = array_slice($table, $header);
        $this->assertCount(10, $saved);
        $this->assertNotContains('Bukti Screenshot', $table[$header - 1]);
        $this->assertNotContains('Waktu Absen', $table[$header - 1]);
        foreach ($saved as $values) {
            $row = array_combine($table[$header - 1], $values);
            foreach (['Status Kehadiran', ...TrainingStepColumns::MEETING_ATTENDANCE_HEADINGS] as $column) {
                $this->assertSame($details[$row['Nama Peserta']][$column], $row[$column]);
            }
        }
        $this->assertNotContains('Keterangan Presensi', $table[$header - 1]);
        $this->assertArrayNotHasKey('Keterangan Presensi', $ana);
        $this->assertSame('ONCAM', $ana['Keterangan']);
        $hana = collect($summaryTable)->sole(fn ($row) => $row[2] === 'Hana Sinta');
        $this->assertSame('OFFCAM 10 menit (3 kali)', end($hana));
        $this->assertSame('Sudah diisi', $ana['Evaluasi']);
        $budi = array_combine($summaryTable[$this->rekapHeadingRow($summary) - 1], collect($summaryTable)->sole(fn ($row) => $row[2] === 'Budi Utama'));
        $this->assertArrayNotHasKey('Durasi (menit)', $budi);
        $this->assertSame(75, $details['Budi Utama']['Lama di Meeting (menit)']);
        $this->assertSame(['Hadir', 'Belum diisi', 'Terlambat 15 menit - ONCAM'], [$budi['Kehadiran'], $budi['Evaluasi'], $budi['Keterangan']]);
        $this->assertSame(9, count(array_filter($details, fn ($row) => $row['Status Kehadiran'] === 'Hadir')));
        $this->assertSame('Terlambat 15 menit', $details['Budi Utama']['Ketepatan Waktu']);
        $this->assertSame('Hadir', $details['Budi Utama']['Status Kehadiran']);
        $this->assertSame(20, $details['Citra Sari']['Lama di Meeting (menit)']);
        $this->assertSame('Hadir', $details['Citra Sari']['Status Kehadiran']);
        $this->assertSame(80, $details['Fajar Hadi']['Lama di Meeting (menit)']);
        $this->assertSame('Hadir', $details['Indra Jaya']['Status Kehadiran']);
        $this->assertSame('OFFCAM 10 menit (3 kali)', $details['Hana Sinta']['Kamera']);
        $this->assertSame('OFFCAM 10 menit (1 kali)', $details['Fajar Hadi']['Kamera']);
        $this->assertSame('OFFCAM 70 menit (2 kali)', $details['Gita Dewi']['Kamera']);
        $this->assertSame('OFFCAM sepanjang sesi (90 menit)', $details['Dedi Wijaya']['Kamera']);
        $this->assertSame('Galaxy A55', $details['Hana Sinta']['Nama di Meeting']);
        $this->assertSame('Hadir', $details['Eka Lestari']['Status Kehadiran']);
        $this->assertSame('-', $details['Eka Lestari']['Kamera']);
        $this->assertSame('Hadir', $details['Dedi Wijaya']['Status Kehadiran']);
        $this->assertSame('Tidak Hadir', $details['Joko Santoso']['Status Kehadiran']);
        $this->assertSame('Hadir', $details['Gita Dewi']['Status Kehadiran']);
    }

    public function test_pairings_follow_the_camera_recap_and_recorded_participants_default_to_present(): void
    {
        $training = $this->training();
        [$bagus, $daniS, $daniK, $sari, $wawan, $nia] = array_map(
            fn (string $name) => $this->participant($training, $name),
            ['Bagus Dimas Putra', 'Dani Suryadinata', 'Dani Kurniawan', 'Sari Utami', 'Wawan', 'Nia Baru'],
        );
        // Pelatih sudah memastikan dua nama di Rekap Kamera. Kemiripan nama tidak mengenali "Dimas Cs Kota" dan
        // memilih Dani yang lain untuk "danis".
        $bagus->update(['meeting_display_name' => 'Dimas Cs Kota']);
        $daniK->update(['meeting_display_name' => 'DANIS']);
        // Nama pengganti platform bisa dipakai banyak orang, jadi tidak dipakai untuk memasangkan.
        $nia->update(['meeting_display_name' => 'Peserta Zoom']);
        // Sari ditandai tidak hadir sebelum presensinya diambil dari meeting; Wawan sudah absen di portal.
        $sari->update(['attendance_status' => 'tidak_hadir']);
        $wawan->update(['attendance_status' => 'hadir', 'attended_at' => now()->setTime(14, 28)]);
        $monitor = $this->monitor($training);
        $this->event($monitor, 'join', '1', 'Dimas Cs Kota', '14:25:00');
        $this->event($monitor, 'join', '2', 'danis', '14:26:00');
        $this->event($monitor, 'join', '3', 'Sari Utami', '14:27:00');
        $this->event($monitor, 'join', '4', 'Peserta Zoom', '14:28:00');
        $this->actingAs($this->admin);
        $page = route('training.meeting.show', $training);
        $save = route('training.meeting.attendance', $training);

        $response = $this->get($page)->assertOk()->assertDontSee('Pilih bila benar');
        $attendance = $response->viewData('attendance');
        $this->assertSame(
            [$bagus->id => '1', $daniS->id => null, $daniK->id => '2', $sari->id => '3', $wawan->id => null, $nia->id => null],
            $attendance['suggested'],
        );
        $this->assertSame(['Peserta Zoom'], $attendance['unpaired']);
        $this->assertSame([[], []], [$attendance['saved'], $attendance['hints']]);
        // Yang tercatat bergabung dipilih hadir walau status lamanya tidak hadir; yang tidak tercatat mengikuti
        // presensi yang sudah ada.
        $statuses = $this->selectedStatuses($response);
        $this->assertSame(
            [$bagus->id => 'hadir', $daniS->id => 'tidak_hadir', $daniK->id => 'hadir', $sari->id => 'hadir', $wawan->id => 'hadir', $nia->id => 'tidak_hadir'],
            $statuses,
        );

        $rows = [];
        foreach ($attendance['suggested'] as $participantId => $key) {
            $rows[$participantId] = ['person' => (string) $key, 'status' => $statuses[$participantId]];
        }
        $this->post($save, ['rows' => $rows])->assertSessionHasNoErrors();
        $this->assertSame(['hadir', 'Dimas Cs Kota'], [$bagus->refresh()->attendance_status, $bagus->attendance_meeting_name]);
        $this->assertSame(['hadir', 'danis'], [$daniK->refresh()->attendance_status, $daniK->attendance_meeting_name]);
        $this->assertSame(['tidak_hadir', 'Catatan meeting: tidak tercatat di Zoom'], [$daniS->refresh()->attendance_status, $daniS->attendance_notes]);
        $this->assertSame(['hadir', 'Catatan meeting: masuk 14:27 sebagai "Sari Utami", tepat waktu'], [$sari->refresh()->attendance_status, $sari->attendance_notes]);
        $this->assertSame(['hadir', 'Catatan meeting: ditandai hadir, tidak tercatat di Zoom'], [$wawan->refresh()->attendance_status, $wawan->attendance_notes]);

        // Dani Suryadinata baru terekam setelah presensi disimpan. Yang sudah disimpan tampil apa adanya; calonnya hanya
        // petunjuk, supaya menyimpan ulang seluruh baris tidak mengubah keputusan pelatih dengan sendirinya.
        $this->event($monitor, 'join', '5', 'Dani Suryadinata', '15:10:00');
        $response = $this->get($page)->assertOk()->assertSee('Usulan: Dani Suryadinata. Pilih bila benar.');
        $attendance = $response->viewData('attendance');
        $this->assertNull($attendance['suggested'][$daniS->id]);
        $this->assertSame([$daniS->id => '5'], $attendance['hints']);
        $this->assertEqualsCanonicalizing(['Peserta Zoom', 'Dani Suryadinata'], $attendance['unpaired']);
        $this->assertCount(6, $attendance['saved']);
        $this->assertSame('tidak_hadir', $this->selectedStatuses($response)[$daniS->id]);

        // Peserta terpasang yang ditandai tidak hadir oleh pelatih tetap tidak hadir saat diperiksa ulang.
        $this->post($save, ['rows' => [$sari->id => ['person' => '3', 'status' => 'tidak_hadir']]])->assertSessionHasNoErrors();
        $response = $this->get($page)->assertOk();
        $this->assertSame('3', $response->viewData('attendance')['suggested'][$sari->id]);
        $this->assertSame('tidak_hadir', $this->selectedStatuses($response)[$sari->id]);
    }

    /**
     * Status presensi yang terpilih di kartu Presensi dari meeting, per id peserta.
     *
     * @return array<int, string>
     */
    private function selectedStatuses(TestResponse $response): array
    {
        $html = new \DOMDocument;
        @$html->loadHTML($response->getContent());
        $statuses = [];
        /** @var \DOMElement $option */
        foreach ((new \DOMXPath($html))->query('//select[@data-attendance-status]/option[@selected]') as $option) {
            /** @var \DOMElement $select */
            $select = $option->parentNode;
            preg_match('/rows\[(\d+)\]/', $select->getAttribute('name'), $match);
            $statuses[(int) $match[1]] = $option->getAttribute('value');
        }

        return $statuses;
    }

    private function account(): MeetingAccount
    {
        return MeetingAccount::create([
            'user_id' => $this->admin->id,
            'name' => 'Zoom Pemateri',
            'provider' => 'zoom',
            'credentials' => ['client_id' => 'client', 'client_secret' => 'secret'],
        ]);
    }

    /** Pelatihan Zoom dengan monitoring aktif; bawaannya presensi diambil dari catatan meeting. */
    private function training(array $attributes = []): Training
    {
        return Training::create([
            'title' => 'Uji Cara Presensi',
            'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(),
            'start_time' => '14:30',
            'end_time' => '16:00',
            'status' => 'ongoing',
            'meeting_link' => 'https://zoom.us/j/123456789',
            'meeting_platform' => 'zoom',
            'meeting_monitoring_enabled' => true,
            'meeting_account_id' => $this->account()->id,
            'has_attendance' => true,
            'attendance_source' => Training::ATTENDANCE_FROM_MEETING,
            // Rekapnya hanya berisi kolom presensi.
            'has_pretest' => false,
            'has_posttest' => false,
            'has_evaluation' => false,
            'setup_completed_at' => now(),
            ...$attributes,
        ])->refresh();
    }

    private function participant(Training $training, string $name): TrainingParticipant
    {
        return TrainingParticipant::createFor($training, User::factory()->staff()->create(['nama_lengkap' => $name])->id);
    }

    /** Sesi monitoring rapat 123456789 yang merekam pukul 14:20 sampai 16:00. */
    private function monitor(Training $training): TrainingMeetingMonitor
    {
        return TrainingMeetingMonitor::create([
            'id' => (string) Str::uuid(),
            'training_id' => $training->id,
            'user_id' => $this->admin->id,
            'provider' => 'zoom',
            'meeting_code' => '123456789',
            'account_revision' => str_repeat('a', 64),
            'started_at' => now()->setTime(14, 20),
            'last_seen_at' => now()->setTime(16, 0),
            'ended_at' => now()->setTime(16, 0),
        ]);
    }

    private function event(TrainingMeetingMonitor $monitor, string $type, string $key, string $name, string $time, ?bool $cameraOn = null): void
    {
        TrainingMeetingEvent::forceCreate([
            'monitor_id' => $monitor->id,
            'event_id' => (string) Str::uuid(),
            'type' => $type,
            'observed_at' => now()->setTimeFromTimeString($time),
            'participant_key' => $key,
            'name' => $name,
            'camera_on' => $cameraOn,
        ]);
    }

    /**
     * Baris data sheet rincian rekap (di sini hanya Presensi), per nama peserta, dipetakan ke judul kolomnya.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rekapRows(Training $training): array
    {
        return $this->rekapDetailRows($training->fresh());
    }
}
