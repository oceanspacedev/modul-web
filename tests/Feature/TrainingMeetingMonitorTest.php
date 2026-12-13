<?php

namespace Tests\Feature;

use App\Models\MeetingAccount;
use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Models\TrainingMeetingEvent;
use App\Models\TrainingMeetingMonitor;
use App\Models\TrainingParticipant;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrainingMeetingMonitorTest extends TestCase
{
    public function test_duplicate_batches_preserve_zoom_observations_and_official_attendance(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $participant = TrainingParticipant::createFor($training, User::factory()->staff()->create()->id);
        $id = (string) Str::uuid();
        $start = route('training.meeting.monitors.start', $training);
        $sync = route('training.meeting.monitors.sync', [$training, $id]);
        $end = route('training.meeting.monitors.end', [$training, $id]);
        $this->actingAs($admin);
        $join = $this->join($training);

        $this->postJson($start, ['id' => $id, ...$join])
            ->assertOk()->assertExactJson(['id' => $id]);
        $this->postJson($start, ['id' => $id, ...$join])->assertOk();
        $this->postJson($start, ['id' => (string) Str::uuid(), ...$join])
            ->assertConflict()->assertJsonPath('code', 'monitor_busy');

        $event = [
            'id' => (string) Str::uuid(),
            'type' => 'camera',
            'observed_at' => now()->utc()->setMicrosecond(123000)->toISOString(),
            'participant_key' => '42',
            'name' => 'Nama dari Zoom',
            'camera_on' => false,
        ];
        $this->postJson($sync, ['events' => [$event]])->assertNoContent();
        $this->postJson($sync, ['events' => [[...$event, 'name' => 'Pengiriman ulang', 'camera_on' => true]]])
            ->assertNoContent();

        $record = TrainingMeetingEvent::sole();
        $this->assertSame('Nama dari Zoom', $record->name);
        $this->assertFalse($record->camera_on);
        $this->assertSame('123', $record->observed_at->format('v'));
        $this->assertSame('pending', $participant->refresh()->attendance_status);
        $this->assertNull($participant->attended_at);
        $this->get(route('training.meeting.activity', [$training, 'nama' => 'Nama dari Zoom']))
            ->assertOk()->assertSee('Nama dari Zoom')->assertSee('Off Cam');

        $this->postJson($end)->assertNoContent();
        $this->postJson($end)->assertNoContent();
        $this->postJson($sync, ['events' => []])->assertConflict()->assertJsonPath('code', 'monitor_expired');

        $training->update(['meeting_monitoring_enabled' => false]);
        $this->get(route('training.meeting.activity', $training))->assertOk()->assertSee('Nama dari Zoom');
    }

    public function test_live_monitor_saves_public_zoom_chat_once_and_lists_it(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $id = (string) Str::uuid();
        $sync = route('training.meeting.monitors.sync', [$training, $id]);
        $this->actingAs($admin);
        $this->postJson(route('training.meeting.monitors.start', $training), ['id' => $id, ...$this->join($training)])
            ->assertOk();

        $chat = [
            'id' => 'zoom-msg-1',
            'sent_at' => now()->subMinutes(5)->utc()->toISOString(),
            'sender' => 'Machpudin Apud',
            'message' => "Bagaimana kalau stok di sistem berbeda?\nMohon dijelaskan",
        ];
        $this->postJson($sync, ['events' => [], 'chats' => [$chat]])->assertNoContent();
        // A retried batch, even with changed text, keeps the first copy.
        $this->postJson($sync, ['events' => [], 'chats' => [[...$chat, 'message' => 'Pengiriman ulang']]])
            ->assertNoContent();
        $this->postJson($sync, ['events' => [], 'chats' => [[...$chat, 'id' => 'zoom-msg-2', 'sent_at' => now()->addMinutes(10)->utc()->toISOString()]]])
            ->assertUnprocessable()->assertJsonValidationErrors('chats.0.sent_at');

        $message = TrainingMeetingChatMessage::sole();
        $this->assertSame('Machpudin Apud', $message->sender);
        $this->assertSame("Bagaimana kalau stok di sistem berbeda?\nMohon dijelaskan", $message->message);
        $this->assertSame('zoom', $message->provider);
        $this->assertSame('123456789', $message->meeting_code);
        $this->assertSame(now()->subMinutes(5)->format('Y-m-d H:i'), substr($message->sent_time, 0, 16));

        $this->get(route('training.meeting.chat.index', $training))
            ->assertOk()->assertSee('Machpudin Apud')->assertSee('Bagaimana kalau stok di sistem berbeda?');
        $this->get(route('training.meeting.show', $training))
            ->assertOk()->assertSee('Machpudin Apud')->assertSee('Chat ke semua peserta tercatat otomatis');
    }

    public function test_activity_history_can_be_narrowed_by_kind_camera_and_name(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $monitor = TrainingMeetingMonitor::create([
            'id' => (string) Str::uuid(),
            'training_id' => $training->id,
            'user_id' => $admin->id,
            'provider' => 'zoom',
            'meeting_code' => '123456789',
            'account_revision' => str_repeat('a', 64),
            'started_at' => now()->subHour(),
            'last_seen_at' => now(),
            'ended_at' => now(),
        ]);
        foreach ([
            ['join', 'Ana Peserta', true, 50],
            ['camera', 'Ana Peserta', false, 40],
            ['leave', 'Ana Peserta', null, 30],
            ['present', 'Budi Tamu', false, 20],
            ['camera', 'Budi Tamu', true, 10],
        ] as $index => [$type, $name, $camera, $minutesAgo]) {
            TrainingMeetingEvent::forceCreate([
                'monitor_id' => $monitor->id,
                'event_id' => (string) Str::uuid(),
                'type' => $type,
                'observed_at' => now()->subMinutes($minutesAgo),
                'participant_key' => (string) $index,
                'name' => $name,
                'camera_on' => $camera,
            ]);
        }
        $this->actingAs($admin);
        $page = fn (array $query = []) => $this->get(route('training.meeting.show', [$training, ...$query]))->assertOk();
        $log = route('training.meeting.show', $training).'?meeting=123456789';

        // Tab jenis aktivitas membawa jumlahnya, dan tautannya kembali ke bagian riwayat di halaman meeting.
        $page()->assertSeeInOrder(['data-tab="semua" data-count="5"', 'data-tab="masuk" data-count="2"', 'data-tab="keluar" data-count="1"', 'data-tab="kamera" data-count="2"'], false)
            ->assertSee(e($log.'&jenis=keluar#meeting-log'), false)
            ->assertSee(e($log.'&nama=Budi%20Tamu#meeting-log'), false)
            ->assertSee('Sudah di rapat')
            ->assertSeeInOrder(['Budi Tamu', 'Ana Peserta']);

        $page(['jenis' => 'keluar'])->assertSee('Ana Peserta')->assertDontSee('Budi Tamu')->assertSee('Total 1 aktivitas');
        $page(['kamera' => 'off'])->assertSee('Total 2 aktivitas')
            ->assertSeeInOrder(['data-tab="semua" data-count="2"', 'data-tab="masuk" data-count="1"', 'data-tab="keluar" data-count="0"', 'data-tab="kamera" data-count="1"'], false);
        $page(['nama' => 'Budi', 'sort' => 'waktu', 'arah' => 'asc'])->assertDontSee('Ana Peserta')->assertSee('Total 2 aktivitas')
            ->assertSeeInOrder(['Sudah di rapat', 'On Cam']);
        $page(['nama' => 'Tidak Ada'])->assertSee('Tidak ada aktivitas yang cocok');

        // Isi yang dimuat ulang selama monitoring memakai keadaan tabel yang sama dan tetap menaut ke halaman meeting.
        $this->get(route('training.meeting.activity', [$training, 'jenis' => 'masuk', 'per_page' => 10]))
            ->assertOk()->assertSee('Total 2 aktivitas')->assertSee('10 baris')
            ->assertSee(e(route('training.meeting.show', $training).'?jenis=masuk&per_page=25&meeting=123456789#meeting-log'), false)
            ->assertDontSee('meeting/activity');
    }

    public function test_activity_history_can_be_summarised_per_participant(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $monitor = TrainingMeetingMonitor::create([
            'id' => (string) Str::uuid(),
            'training_id' => $training->id,
            'user_id' => $admin->id,
            'provider' => 'zoom',
            'meeting_code' => '123456789',
            'account_revision' => str_repeat('a', 64),
            'started_at' => now()->subHour(),
            'last_seen_at' => now(),
            'ended_at' => now(),
        ]);
        // Ana keluar lalu masuk lagi dengan ID baru (seperti Zoom) dan tetap satu orang; Budi tidak pernah keluar.
        foreach ([
            ['join', '1', 'Ana Peserta', true, 50],
            ['camera', '1', 'Ana Peserta', false, 45],
            ['leave', '1', 'Ana Peserta', null, 40],
            ['join', '9', 'Ana Peserta', false, 35],
            ['camera', '9', 'Ana Peserta', true, 30],
            ['leave', '9', 'Ana Peserta', null, 5],
            ['present', '2', 'Budi Tamu', false, 20],
        ] as [$type, $key, $name, $camera, $minutesAgo]) {
            TrainingMeetingEvent::forceCreate([
                'monitor_id' => $monitor->id,
                'event_id' => (string) Str::uuid(),
                'type' => $type,
                'observed_at' => now()->subMinutes($minutesAgo),
                'participant_key' => $key,
                'name' => $name,
                'camera_on' => $camera,
            ]);
        }
        $this->actingAs($admin);
        $page = route('training.meeting.show', $training);
        $summary = fn (array $query = []) => $this->get(route('training.meeting.show', [$training, 'tampilan' => 'peserta', ...$query]))->assertOk();

        // Daftar kejadian menaut ke ringkasan; ringkasan menaut balik ke daftar kejadian dan ke perjalanan tiap orang.
        $this->get($page)->assertOk()->assertSee(e($page.'?meeting=123456789&tampilan=peserta#meeting-log'), false);
        $response = $summary()->assertSee('data-tab="peserta" data-count="2"', false)
            ->assertSee('data-tab="semua" data-count="7"', false)
            ->assertSee(e($page.'?meeting=123456789&jenis=keluar#meeting-log'), false)
            ->assertSee(e($page.'?meeting=123456789&nama=Ana%20Peserta#meeting-log'), false)
            ->assertSee('Total 2 peserta');
        $rows = collect($response->viewData('rows')->items())->keyBy('name');
        $this->assertSame(['Ana Peserta', 'Budi Tamu'], $rows->keys()->all());
        // Kamera yang masih mati saat masuk ulang tidak dihitung mati lagi.
        $this->assertSame([false, 2, true, 1, 6], [$rows['Ana Peserta']['in_meeting'], $rows['Ana Peserta']['leaves'], $rows['Ana Peserta']['camera_on'], $rows['Ana Peserta']['off_count'], $rows['Ana Peserta']['events']]);
        $this->assertSame([true, 0, false, 1, null], [$rows['Budi Tamu']['in_meeting'], $rows['Budi Tamu']['leaves'], $rows['Budi Tamu']['camera_on'], $rows['Budi Tamu']['off_count'], $rows['Budi Tamu']['last_leave_at']]);

        $summary(['status' => 'belum_keluar'])->assertSee('Total 1 peserta')->assertSee('Budi Tamu')->assertDontSee('Ana Peserta');
        $summary(['kamera_akhir' => 'on'])->assertSee('Total 1 peserta')->assertSee('Ana Peserta')->assertDontSee('Budi Tamu');
        $summary(['nama' => 'budi'])->assertSee('data-tab="peserta" data-count="1"', false)->assertDontSee('Ana Peserta');
        $summary(['sort' => 'jumlah_keluar'])->assertSeeInOrder(['Ana Peserta', 'Budi Tamu']);
        $summary(['sort' => 'keluar', 'arah' => 'asc'])->assertSeeInOrder(['Ana Peserta', 'Budi Tamu']);
        $summary(['nama' => 'Tidak Ada'])->assertSee('Tidak ada peserta yang cocok');

        $this->get(route('training.meeting.activity', [$training, 'tampilan' => 'peserta']))
            ->assertOk()->assertSee('Total 2 peserta')->assertSee('name="tampilan" value="peserta"', false);
    }

    public function test_participant_summary_marks_who_joined_on_time_or_late(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $training->update(['start_time' => '14:30']);
        // Petugas sudah siaga sejak 14:20; pelatihan mulai 14:30.
        $monitor = TrainingMeetingMonitor::create([
            'id' => (string) Str::uuid(),
            'training_id' => $training->id,
            'user_id' => $admin->id,
            'provider' => 'zoom',
            'meeting_code' => '123456789',
            'account_revision' => str_repeat('a', 64),
            'started_at' => now()->setTime(14, 20),
            'last_seen_at' => now(),
            'ended_at' => now(),
        ]);
        foreach ([
            ['join', '1', 'Ana Awal', '14:22:00'],
            ['join', '2', 'Budi Pas', '14:30:00'],
            ['join', '3', 'Cici Telat', '14:34:10'],
            // Ana keluar lalu masuk lagi setelah mulai: tetap tepat waktu, karena yang dinilai jam masuk pertamanya.
            ['leave', '1', 'Ana Awal', '14:40:00'],
            ['join', '11', 'Ana Awal', '14:45:00'],
            // Tercatat sudah di rapat setelah jam mulai: jam masuknya tidak diketahui.
            ['present', '4', 'Dedi Samar', '14:50:00'],
        ] as [$type, $key, $name, $time]) {
            TrainingMeetingEvent::forceCreate([
                'monitor_id' => $monitor->id,
                'event_id' => (string) Str::uuid(),
                'type' => $type,
                'observed_at' => now()->setTimeFromTimeString($time),
                'participant_key' => $key,
                'name' => $name,
                'camera_on' => null,
            ]);
        }
        $this->actingAs($admin);
        $summary = fn (array $query = []) => $this->get(route('training.meeting.show', [$training, 'tampilan' => 'peserta', ...$query]))->assertOk();

        $rows = collect($summary()->assertSee('Tepat waktu')->assertSee('Terlambat 5 menit')->assertSee('Tidak diketahui')
            ->viewData('rows')->items())->keyBy('name');
        $this->assertSame(
            ['Ana Awal' => true, 'Budi Pas' => true, 'Cici Telat' => false, 'Dedi Samar' => null],
            $rows->map(fn (array $person) => $person['on_time'])->all(),
        );

        $summary(['ketepatan' => 'terlambat'])->assertSee('Total 1 peserta')->assertSee('Cici Telat')->assertDontSee('Ana Awal');
        $summary(['ketepatan' => 'tepat'])->assertSee('Total 2 peserta')->assertDontSee('Cici Telat')->assertDontSee('Dedi Samar');

        // Batas tepat waktu diatur pelatih per pelatihan: dimundurkan ke 14:35, Cici ikut tepat waktu.
        $rules = route('training.meeting.rules', $training);
        $page = route('training.meeting.show', $training);
        $this->from($page)->patch($rules, ['meeting_on_time_until' => '14:35', 'meeting_camera_from' => '14:25', 'meeting_camera_until' => '16:00'])
            ->assertRedirect($page)->assertSessionHas('success');
        $this->assertSame(['14:35', '14:25', '16:00'], [
            $training->refresh()->meetingOnTimeUntil()->format('H:i'), $training->meetingCameraFrom()->format('H:i'), $training->meetingCameraUntil()->format('H:i'),
        ]);
        $this->get($page)->assertOk()->assertSee('name="meeting_on_time_until"', false)->assertSee('value="14:35"', false);
        $summary(['ketepatan' => 'tepat'])->assertSee('Total 3 peserta')->assertSee('Cici Telat');

        // Dimajukan ke 14:25: Budi yang masuk 14:30 jadi terlambat 5 menit.
        $this->patch($rules, ['meeting_on_time_until' => '14:25'])->assertSessionHasNoErrors();
        $summary(['ketepatan' => 'terlambat'])->assertSee('Total 2 peserta')->assertSee('Budi Pas')->assertSee('Terlambat 5 menit');

        // Dikosongkan kembali ke jam mulai pelatihan; jam akhir kamera harus setelah jam mulainya.
        $this->patch($rules, [])->assertSessionHasNoErrors();
        $this->assertSame([null, null, null], [$training->refresh()->meeting_on_time_until, $training->meeting_camera_from, $training->meeting_camera_until]);
        $this->assertSame('14:30', $training->meetingOnTimeUntil()->format('H:i'));
        $this->patch($rules, ['meeting_camera_until' => '14:30'])->assertSessionHasErrors('meeting_camera_until');
        $this->patch($rules, ['meeting_on_time_until' => 'sore'])->assertSessionHasErrors('meeting_on_time_until');
        $this->actingAs(User::factory()->staff()->create())->patch($rules, ['meeting_on_time_until' => '14:40'])->assertRedirect();
        $this->assertNull($training->refresh()->meeting_on_time_until);
    }

    public function test_attendance_can_be_taken_from_the_meeting_after_the_trainer_verifies_it(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $training->update(['start_time' => '14:30', 'is_attendance_active' => true]);
        $participant = fn (string $name) => TrainingParticipant::createFor($training, User::factory()->staff()->create(['nama_lengkap' => $name])->id);
        [$ana, $budi, $cici] = [$participant('Ana Peserta'), $participant('Budi Tamu'), $participant('Cici Absen')];
        $cici->update(['attendance_notes' => 'Izin sakit']);
        $monitor = TrainingMeetingMonitor::create([
            'id' => (string) Str::uuid(),
            'training_id' => $training->id,
            'user_id' => $admin->id,
            'provider' => 'zoom',
            'meeting_code' => '123456789',
            'account_revision' => str_repeat('a', 64),
            'started_at' => now()->setTime(14, 20),
            'last_seen_at' => now(),
            'ended_at' => now(),
        ]);
        foreach ([['1', 'ANA PESERTA', '14:22:00'], ['2', 'Budi Tamu (HP)', '14:36:00'], ['3', 'iPhone Rina', '14:25:00']] as [$key, $name, $time]) {
            TrainingMeetingEvent::forceCreate([
                'monitor_id' => $monitor->id,
                'event_id' => (string) Str::uuid(),
                'type' => 'join',
                'observed_at' => now()->setTimeFromTimeString($time),
                'participant_key' => $key,
                'name' => $name,
                'camera_on' => null,
            ]);
        }
        $this->actingAs($admin);
        $page = route('training.meeting.show', $training);
        $rules = route('training.meeting.rules', $training);
        $save = route('training.meeting.attendance', $training);

        // Bawaannya presensi manual: peserta punya langkah presensi dan halaman meeting tidak menawarkan presensi.
        $this->assertContains(Training::STEP_ATTENDANCE, $training->portalSteps());
        $this->get($page)->assertOk()->assertSee('Cara presensi')->assertSee('Peserta mengisi presensi di portal')->assertDontSee('Presensi dari meeting');
        $this->post($save, ['rows' => [$ana->id => ['person' => '1', 'status' => 'hadir']]])->assertStatus(409);

        // Presensi dari meeting: langkah presensi hilang dari portal, form presensinya tertutup dan tidak bisa dibuka.
        $this->patch($rules, ['attendance_source' => 'meeting'])->assertSessionHasNoErrors();
        $training->refresh();
        $this->assertTrue($training->attendanceFromMeeting());
        $this->assertFalse($training->is_attendance_active);
        $this->assertNotContains(Training::STEP_ATTENDANCE, $training->portalSteps());
        $this->post(route('training.toggle-attendance', $training), ['open' => 1])->assertSessionHas('error');
        $this->assertFalse($training->refresh()->isAttendanceOpen());
        // Kontrol Sesi mengikuti: tidak menawarkan buka presensi atau form presensi, tetapi mengarahkan ke halaman meeting.
        $this->get(route('training.show', [$training, 'bagian' => 'kontrol-sesi']))->assertOk()
            ->assertSee('Diambil dari catatan Zoom')
            ->assertSee($page.'#meeting-attendance', false)
            ->assertSee('diambil dari catatan meeting, tanpa langkah di portal')
            ->assertDontSee(route('training.toggle-attendance', $training).'"', false)
            ->assertDontSee('Wajibkan Foto')
            ->assertDontSee('presensi tidak dipakai');

        // Usulan pasangan: Ana dan Budi cocok dengan nama di meeting, Cici tidak ada. Belum ada yang tersimpan.
        $response = $this->get($page)->assertOk()->assertSee('Presensi dari meeting')->assertSee('Simpan Presensi')->assertSee('iPhone Rina');
        $this->assertSame([$ana->id => '1', $budi->id => '2', $cici->id => null], $response->viewData('attendance')['suggested']);
        $this->assertSame('pending', $ana->refresh()->attendance_status);

        $this->from($page)->post($save, ['rows' => [
            $ana->id => ['person' => '1', 'status' => 'hadir'],
            $budi->id => ['person' => '2', 'status' => 'hadir'],
            $cici->id => ['person' => '', 'status' => 'tidak_hadir'],
        ]])->assertRedirect($page)->assertSessionHas('success', 'Presensi 3 peserta disimpan dari catatan meeting.');

        $this->assertSame(['hadir', '14:22', 'Catatan meeting: masuk 14:22 sebagai "ANA PESERTA", tepat waktu'], [$ana->refresh()->attendance_status, $ana->attended_at->format('H:i'), $ana->attendance_notes]);
        $this->assertSame(['hadir', 'Catatan meeting: masuk 14:36 sebagai "Budi Tamu (HP)", terlambat 6 menit'], [$budi->refresh()->attendance_status, $budi->attendance_notes]);
        // Catatan yang ditulis pelatih sendiri tidak ditimpa.
        $this->assertSame(['tidak_hadir', null, 'Izin sakit'], [$cici->refresh()->attendance_status, $cici->attended_at, $cici->attendance_notes]);

        // Pasangan dibetulkan pelatih: Cici ternyata masuk sebagai "iPhone Rina". Hanya baris yang dikirim yang berubah.
        $cici->update(['attendance_notes' => null]);
        $this->post($save, ['rows' => [$cici->id => ['person' => '3', 'status' => 'hadir']]])->assertSessionHasNoErrors();
        $this->assertSame(['hadir', 'Catatan meeting: masuk 14:25 sebagai "iPhone Rina", tepat waktu'], [$cici->refresh()->attendance_status, $cici->attendance_notes]);
        $this->assertSame('hadir', $budi->refresh()->attendance_status);
        // Pasangan yang dibetulkan dan presensi yang diubah pelatih tampil lagi apa adanya saat diperiksa ulang.
        $this->post($save, ['rows' => [$budi->id => ['person' => '2', 'status' => 'tidak_hadir']]])->assertSessionHasNoErrors();
        $this->assertSame([$ana->id => '1', $budi->id => '2', $cici->id => '3'], $this->get($page)->assertOk()->viewData('attendance')['suggested']);
        $this->get($page)->assertSee('name="rows['.$budi->id.'][status]"', false)
            ->assertSeeInOrder(['name="rows['.$budi->id.'][status]"', '<option value="tidak_hadir" selected', 'name="rows['.$cici->id.'][status]"'], false);
        $this->post($save, ['rows' => [$budi->id => ['person' => '2', 'status' => 'hadir']]])->assertSessionHasNoErrors();
        $this->post($save, ['rows' => [$cici->id => ['person' => '3', 'status' => 'izin']]])->assertSessionHasErrors('rows.'.$cici->id.'.status');

        // Kembali ke presensi manual: langkah presensi peserta kembali, presensi yang sudah tersimpan tetap.
        $this->patch($rules, ['attendance_source' => 'manual'])->assertSessionHasNoErrors();
        $this->assertContains(Training::STEP_ATTENDANCE, $training->refresh()->portalSteps());
        $this->get($page)->assertOk()->assertDontSee('Simpan Presensi');
        $this->assertSame('hadir', $ana->refresh()->attendance_status);
    }

    public function test_meeting_attendance_guards_its_edge_cases(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $training->update(['start_time' => '14:30']);
        $participant = fn (string $name) => TrainingParticipant::createFor($training, User::factory()->staff()->create(['nama_lengkap' => $name])->id);
        [$ana, $budi] = [$participant('Ana Peserta'), $participant('Budi Tamu')];
        $join = function (string $code, string $key, string $name, string $time) use ($training, $admin): void {
            $monitor = TrainingMeetingMonitor::firstOrCreate(['training_id' => $training->id, 'meeting_code' => $code], [
                'id' => (string) Str::uuid(),
                'user_id' => $admin->id,
                'provider' => 'zoom',
                'account_revision' => str_repeat('a', 64),
                'started_at' => now()->setTime(14, 0),
                'last_seen_at' => now(),
                'ended_at' => now(),
            ]);
            TrainingMeetingEvent::forceCreate([
                'monitor_id' => $monitor->id,
                'event_id' => (string) Str::uuid(),
                'type' => 'join',
                'observed_at' => now()->setTimeFromTimeString($time),
                'participant_key' => $key,
                'name' => $name,
                'camera_on' => null,
            ]);
        };
        $join('123456789', '1', 'Ana Peserta', '14:22:00');
        $join('123456789', '2', 'Budi Tamu', '14:25:00');
        $join('987654321', '9', 'Ana Peserta', '14:40:00');
        $this->actingAs($admin);
        $page = route('training.meeting.show', $training);
        $rules = route('training.meeting.rules', $training);
        $save = route('training.meeting.attendance', $training);

        // Presensi yang sudah diisi peserta sendiri di portal tetap memakai usulan pasangan, bukan "tidak ada di meeting".
        $ana->update(['attendance_status' => 'hadir', 'attended_at' => now(), 'attendance_notes' => null]);
        $this->patch($rules, ['attendance_source' => 'meeting'])->assertSessionHasNoErrors();
        $this->assertSame([$ana->id => '1', $budi->id => '2'], $this->get($page)->viewData('attendance')['suggested']);

        // Selama presensi diambil dari meeting, presensi manual tidak bisa terbuka lewat jalan mana pun.
        $training->refresh()->update(['is_attendance_active' => true, 'attendance_closes_at' => now()->addHour()]);
        $this->assertFalse($training->refresh()->isAttendanceOpen());
        $this->assertNull($training->attendance_closes_at);

        // Satu nama di meeting hanya untuk satu peserta, dan nama yang tidak ada di rapat itu ditolak.
        $this->post($save, ['rows' => [
            $ana->id => ['person' => '1', 'status' => 'hadir'],
            $budi->id => ['person' => '1', 'status' => 'hadir'],
        ]])->assertSessionHasErrors('rows');
        $this->post($save, ['rows' => [$budi->id => ['person' => 'tidak-ada', 'status' => 'hadir']]])->assertSessionHasErrors('rows');
        $this->assertSame('pending', $budi->refresh()->attendance_status);

        // Presensi disimpan dari rapat yang sedang dipilih di halaman, bukan selalu rapat yang sekarang.
        $this->get($page.'?meeting=987654321')->assertOk()->assertSee(route('training.meeting.attendance', [$training, 'meeting' => '987654321']), false);
        $this->post(route('training.meeting.attendance', [$training, 'meeting' => '987654321']), ['rows' => [$ana->id => ['person' => '9', 'status' => 'hadir']]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Catatan meeting: masuk 14:40 sebagai "Ana Peserta", terlambat 10 menit', $ana->refresh()->attendance_notes);
        // Budi hadir menurut rapat pertama; menyimpan dari rapat kedua (tempat ia tidak ada) tidak menimpa catatannya.
        $first = route('training.meeting.attendance', [$training, 'meeting' => '123456789']);
        $this->post($first, ['rows' => [$budi->id => ['person' => '2', 'status' => 'hadir']]])->assertSessionHasNoErrors();
        $this->assertNull($this->get($page.'?meeting=987654321')->assertSee('dari rapat 123456789')->viewData('attendance')['suggested'][$budi->id]);
        $this->post(route('training.meeting.attendance', [$training, 'meeting' => '987654321']), ['rows' => [$budi->id => ['person' => '', 'status' => 'hadir']]])
            ->assertSessionHas('success', 'Presensi 0 peserta disimpan dari catatan meeting.');
        $this->assertSame(['Budi Tamu', '123456789', 'Catatan meeting: masuk 14:25 sebagai "Budi Tamu", tepat waktu'], [$budi->refresh()->attendance_meeting_name, $budi->attendance_meeting_code, $budi->attendance_notes]);
        $this->assertSame('2', $this->get($page.'?meeting=123456789')->viewData('attendance')['suggested'][$budi->id]);
        // Peserta pelatihan lain tidak ikut tersimpan.
        $other = TrainingParticipant::createFor($this->training($admin), User::factory()->staff()->create()->id);
        $this->post($save, ['rows' => [$other->id => ['person' => '', 'status' => 'tidak_hadir']]])
            ->assertSessionHas('success', 'Presensi 0 peserta disimpan dari catatan meeting.');
        $this->assertSame('pending', $other->refresh()->attendance_status);

        // Pelatihan tatap muka tidak punya catatan meeting untuk dijadikan presensi.
        $training->update(['attendance_source' => 'manual', 'meeting_link' => null]);
        $this->patch($rules, ['attendance_source' => 'meeting'])->assertSessionHasErrors('attendance_source');
        $this->assertSame('manual', $training->refresh()->attendance_source);
    }

    public function test_expired_monitor_is_not_resumed_or_accessible_by_another_trainer(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $id = (string) Str::uuid();
        $start = route('training.meeting.monitors.start', $training);
        $sync = route('training.meeting.monitors.sync', [$training, $id]);

        $this->actingAs($admin);
        $join = $this->join($training);
        $this->postJson($start, ['id' => $id, ...$join])->assertOk();
        $this->actingAs(User::factory()->staff()->create())
            ->postJson($sync, ['events' => []])->assertForbidden();
        $this->actingAs(User::factory()->staff()->trainer()->create())
            ->postJson($sync, ['events' => []])->assertNotFound();
        $this->travel(46)->seconds();
        $this->actingAs($admin)->postJson($sync, ['events' => []])
            ->assertConflict()->assertJsonPath('code', 'monitor_expired');
        $this->postJson(route('training.meeting.monitors.end', [$training, $id]))->assertNoContent();
        $this->assertNull(TrainingMeetingMonitor::findOrFail($id)->ended_at);

        $newId = (string) Str::uuid();
        $this->postJson($start, ['id' => $newId, ...$join])->assertOk();
        $training->update(['meeting_link' => 'https://zoom.us/j/987654321']);
        $this->postJson(route('training.meeting.monitors.sync', [$training, $newId]), ['events' => []])
            ->assertConflict()->assertJsonPath('code', 'meeting_changed');
    }

    public function test_turning_off_monitoring_and_rotating_credentials_invalidate_a_running_session(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $training = $this->training($admin);
        $this->actingAs($admin);

        $firstJoin = $this->join($training);
        $start = route('training.meeting.monitors.start', $training);
        $firstId = (string) Str::uuid();
        $this->postJson($start, ['id' => $firstId, ...$firstJoin])->assertOk();
        $training->update(['meeting_monitoring_enabled' => false]);
        $this->postJson(route('training.meeting.monitors.sync', [$training, $firstId]), ['events' => []])
            ->assertConflict()->assertJsonPath('code', 'monitor_unavailable');
        $this->postJson($start, ['id' => (string) Str::uuid(), ...$firstJoin])
            ->assertConflict()->assertJsonPath('code', 'monitor_unavailable');

        $training->update(['meeting_monitoring_enabled' => true]);
        $this->postJson($start, ['id' => (string) Str::uuid(), ...$firstJoin])
            ->assertConflict()->assertJsonPath('code', 'meeting_changed');
        $secondId = (string) Str::uuid();
        $this->postJson($start, ['id' => $secondId, ...$this->join($training)])->assertOk();
        $account = $training->meetingAccount()->firstOrFail();
        $account->update(['credentials' => [...$account->credentials, 'client_secret' => 'rotated']]);
        $this->postJson(route('training.meeting.monitors.sync', [$training, $secondId]), ['events' => []])
            ->assertConflict()->assertJsonPath('code', 'meeting_changed');
    }

    private function join(Training $training): array
    {
        $data = $this->postJson(route('training.meeting.join', $training))->assertOk()->json();

        return [
            'meeting_code' => $data['meetingCode'],
            'account_revision' => $data['accountRevision'],
        ];
    }

    private function training(User $trainer): Training
    {
        $account = MeetingAccount::create([
            'user_id' => $trainer->id,
            'name' => 'Zoom Pemateri',
            'provider' => 'zoom',
            'credentials' => ['client_id' => 'client', 'client_secret' => 'secret'],
        ]);

        return Training::create([
            'title' => 'Uji Aktivitas Zoom',
            'trainer_id' => $trainer->id,
            'training_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => 'ongoing',
            'meeting_link' => 'https://zoom.us/j/123456789',
            'meeting_platform' => 'zoom',
            'meeting_monitoring_enabled' => true,
            'meeting_account_id' => $account->id,
        ]);
    }
}
