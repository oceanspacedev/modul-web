<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Models\Training;
use App\Models\TrainingEvaluation;
use App\Models\TrainingParticipant;
use App\Models\TrainingQuestion;
use App\Models\TrainingQuizResult;
use App\Models\User;
use App\Services\WhatsAppService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReadsTrainingRekap;
use Tests\TestCase;

/**
 * Pemateri menjalankan pelatihan dengan cara berbeda-beda: pretest saja, posttest saja, keduanya, hanya form
 * evaluasi, atau hanya sesi dan presensi. Setiap kombinasi harus bisa dijalankan dari awal sampai rekap tanpa
 * tampilan atau angka yang menganggap "kuis = posttest".
 */
class TrainingScenarioTest extends TestCase
{
    use ReadsTrainingRekap;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'admin')->sole();
    }

    private function training(bool $pretest, bool $posttest, bool $evaluation, string $token = 'token_skenario'): Training
    {
        $training = Training::create([
            'title' => 'Pelatihan Skenario', 'trainer_id' => $this->admin->id, 'training_date' => now()->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:00', 'meeting_link' => 'https://zoom.us/test',
            'status' => TrainingStatus::Ongoing, 'setup_completed_at' => now(),
            'has_pretest' => $pretest, 'has_posttest' => $posttest, 'has_evaluation' => $evaluation,
        ]);
        TrainingQuestion::create([
            'training_id' => $training->id, 'type' => 'multiple_choice', 'question' => 'APD utama?',
            'option_a' => 'Helm', 'option_b' => 'Topi', 'correct_answer' => 'a',
        ]);
        TrainingParticipant::create([
            'training_id' => $training->id, 'user_id' => User::factory()->staff()->create(['nama_lengkap' => 'Budi Peserta'])->id,
            'token' => $token, 'attendance_status' => 'pending',
        ]);

        return $training;
    }

    private function participant(Training $training): TrainingParticipant
    {
        return $training->participants()->with(['training.evaluationQuestions', 'quizResult', 'pretestResult', 'evaluation', 'user'])->sole();
    }

    private function quizResult(Training $training, string $phase, float $score): TrainingQuizResult
    {
        $participant = $training->participants()->sole();
        $question = $training->questions()->sole();

        return TrainingQuizResult::create([
            'training_id' => $training->id, 'user_id' => $participant->user_id, 'training_participant_id' => $participant->id,
            'phase' => $phase, 'total_questions' => 1, 'correct_answers' => $score > 0 ? 1 : 0, 'score' => $score, 'mc_score' => $score,
            'essay_status' => 'none', 'attempt_count' => 1, 'submitted_at' => now(),
            'answers' => [$question->id => ['type' => 'multiple_choice', 'user_answer' => 'a', 'correct_answer' => 'a', 'is_correct' => true]],
        ]);
    }

    private function fillEvaluation(Training $training): void
    {
        $participant = $training->participants()->sole();
        TrainingEvaluation::create([
            'training_id' => $training->id, 'training_participant_id' => $participant->id, 'user_id' => $participant->user_id,
            'answers' => $training->evaluationQuestions->mapWithKeys(fn ($question) => [$question->id => $question->type === 'scale' ? 4 : 'Bagus'])->all(),
            'submitted_at' => now(),
        ]);
    }

    /** Selisih jumlah tag pembuka dan penutup div di luar skrip. */
    private function divBalance(string $html): int
    {
        $html = preg_replace('/<script\b.*?<\/script>/s', '', $html);

        return preg_match_all('/<div\b/', $html) - preg_match_all('/<\/div>/', $html);
    }

    /** Baris Budi di sheet rincian rekap (Presensi, Hasil Pretest, Hasil Posttest digabung), per judul kolom. */
    private function rekapRow(Training $training): array
    {
        return $this->rekapDetailRows($training)['Budi Peserta'];
    }

    /** Baris Budi di sheet Hasil Keseluruhan, per judul kolom. */
    private function summaryRow(Training $training): array
    {
        return $this->rekapSummaryRows($training)['Budi Peserta'];
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function scenarios(): array
    {
        return [
            'pretest saja' => [true, false, false],
            'posttest saja' => [false, true, false],
            'pretest dan posttest' => [true, true, false],
            'hanya evaluasi' => [false, false, true],
            'hanya sesi' => [false, false, false],
            'pretest dan evaluasi' => [true, false, true],
            'posttest dan evaluasi' => [false, true, true],
            'semuanya' => [true, true, true],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_every_combination_runs_on_every_page(bool $pretest, bool $posttest, bool $evaluation): void
    {
        $training = $this->training($pretest, $posttest, $evaluation);
        $training->participants()->sole()->update(['attendance_status' => 'hadir']);

        // Pemateri: halaman detail hanya menampilkan apa yang dipakai pelatihan ini.
        $detail = $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk();
        $pretest ? $detail->assertSee('Akses Pretest') : $detail->assertDontSee('Akses Pretest');
        $posttest ? $detail->assertSee($pretest ? 'Akses Posttest' : 'Akses Kuis') : $detail->assertDontSee('Akses Posttest')->assertDontSee('Akses Kuis');
        if ($pretest || $posttest) {
            $detail->assertSee('Soal Kuis (1)')->assertSee('Daftar Peserta &amp; Nilai', false);
        } else {
            $detail->assertDontSee('Soal Kuis (')->assertDontSee('Belum mengerjakan')->assertSee('Tanpa kuis');
        }
        foreach (['Pretest' => $pretest, 'Posttest' => $posttest && $pretest, 'Kuis' => $posttest && ! $pretest] as $phase => $enabled) {
            $label = "<dt>{$phase}</dt>";
            // Judul kolom tabel peserta.
            $heading = "<span>{$phase}</span>";
            if ($enabled) {
                $detail->assertSee($label, false)->assertSee($heading, false);
            } else {
                $detail->assertDontSee($label, false)->assertDontSee($heading, false);
            }
        }
        $evaluation ? $detail->assertSee('<dt>Evaluasi</dt>', false) : $detail->assertDontSee('<dt>Evaluasi</dt>', false);
        $detail->assertDontSee('Rata-rata <span class="text-nowrap">', false);

        // Bagian yang disembunyikan tidak boleh meninggalkan tag penutup yang merusak susunan halaman: selisih tag div
        // halaman detail harus sama dengan halaman lain yang memakai layout yang sama.
        $this->assertSame(
            $this->divBalance($this->actingAs($this->admin)->get(route('training.index'))->getContent()),
            $this->divBalance($detail->getContent()),
            'Tag div halaman detail tidak seimbang.',
        );

        // Peserta: portal dan daftar pelatihan terbuka, hanya dengan langkah yang ada.
        $portal = $this->get('/training/portal/token_skenario')->assertOk();
        $pretest ? $portal->assertSee('id="pretestCard"', false) : $portal->assertDontSee('id="pretestCard"', false);
        $posttest ? $portal->assertSee('id="quizCard"', false) : $portal->assertDontSee('id="quizCard"', false);
        $evaluation ? $portal->assertSee('id="evaluationCard"', false) : $portal->assertDontSee('id="evaluationCard"', false);
        $this->get('/training/portal/token_skenario/status')->assertOk();
        $this->actingAs($training->participants()->sole()->user)->get(route('training.my-trainings'))->assertOk()->assertSee('Pelatihan Skenario');

        // Fase yang tidak diadakan tidak bisa dibuka pemateri maupun peserta.
        if (! $pretest) {
            $this->actingAs($this->admin)->post(route('training.toggle-pretest', $training), ['open' => '1'])->assertSessionHas('error');
            $this->get('/training/portal/token_skenario/pretest')->assertRedirect('/training/portal/token_skenario');
        }
        if (! $posttest) {
            $this->actingAs($this->admin)->post(route('training.toggle-quiz', $training), ['open' => '1'])->assertSessionHas('error');
            $this->get('/training/portal/token_skenario/quiz')->assertRedirect('/training/portal/token_skenario');
        }

        // Rekap: ringkasan di depan, lalu satu sheet rincian hanya untuk langkah yang diadakan. Pretest dan posttest
        // memakai kolom yang sama.
        $sheets = array_keys($this->rekapSheets($training));
        $this->assertSame('Hasil Keseluruhan', $sheets[0]);
        $this->assertNotContains('Ringkasan Tim', $sheets);
        $this->assertNotContains('Keterangan', $sheets);
        $row = $this->rekapRow($training);
        $summary = $this->summaryRow($training);
        foreach (['Pretest' => $pretest, 'Posttest' => $posttest] as $label => $used) {
            $this->assertSame($used, in_array("Hasil {$label}", $sheets, true));
            $this->assertSame($used, array_key_exists("Status {$label}", $row));
            $this->assertSame($used, array_key_exists("Nilai {$label} (0-100)", $row));
            $this->assertSame($used, array_key_exists("Nilai {$label} (0-100)", $summary));
            // Yang belum dikerjakan disebut di kolom Keterangan sheet depan, hanya untuk langkah yang diadakan.
            $this->assertSame($used, str_contains($summary['Keterangan'], 'Belum '.strtolower($label)));
            if ($used) {
                $this->assertSame('Belum Mengerjakan', $row["Status {$label}"]);
                // Belum mengerjakan tidak ditulis 0, supaya tidak tertukar dengan peserta yang nilainya memang 0.
                $this->assertSame('-', $row["Nilai {$label} (0-100)"]);
                $this->assertSame('-', $summary["Nilai {$label} (0-100)"]);
            }
        }
        $this->assertSame($evaluation, in_array('Evaluasi', $sheets, true));
        $this->assertSame($evaluation, str_contains($summary['Keterangan'], 'Belum isi evaluasi'));
        $this->assertArrayNotHasKey('Status Kuis', $row);
        // Soalnya pilihan ganda saja: tidak ada kolom PG/essay terpisah.
        $this->assertSame([], array_values(array_filter(array_keys($row), fn (string $heading) => str_contains($heading, 'Essay') || str_contains($heading, 'PG'))));
        $this->actingAs($this->admin)->post(route('training.export', $training))->assertSessionHasNoErrors();
    }

    public function test_pretest_only_training_treats_the_pretest_as_its_score(): void
    {
        $training = $this->training(pretest: true, posttest: false, evaluation: false);
        $this->actingAs($this->admin)->post(route('training.toggle-pretest', $training), ['open' => '1', 'close_mode' => 'none'])->assertSessionHas('success');

        $this->assertSame('Kerjakan pretest', $this->participant($training)->nextStep()['label']);
        $this->post('/training/portal/token_skenario/pretest', ['answers' => [$training->questions()->sole()->id => 'a']])
            ->assertRedirect('/training/portal/token_skenario/pretest/result');
        $result = TrainingQuizResult::where('phase', 'pretest')->sole();

        // Ringkasan dan tabel peserta memakai nilai pretest, bukan posttest yang tidak ada.
        $this->actingAs($this->admin)->getJson(route('training.live-stats', $training))->assertJson(['quizSubmitted' => 1, 'avgScore' => 100]);
        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()
            ->assertSee('<dt>Pretest</dt>', false)->assertSee('1 PG benar')->assertDontSee('Belum mengerjakan')->assertDontSee('<dt>Kuis</dt>', false)
            ->assertSee(route('training.answer-sheet', [$training, $result]), false)->assertSee('Reset Kuis Peserta');
        $this->actingAs($this->admin)->get(route('training.answer-sheet', [$training, $result]))->assertOk()->assertSee('Lembar Jawaban: Budi Peserta');

        $this->assertSame(['label' => 'Selesai', 'kind' => 'done'], $this->participant($training)->nextStep());
        $this->actingAs($training->participants()->sole()->user)->get(route('training.my-trainings'))->assertOk()->assertSee('Selesai')->assertSee('100');
        $this->assertSame(100.0, $this->rekapRow($training)['Nilai Pretest (0-100)']);
        $this->assertArrayNotHasKey('Status Posttest', $this->rekapRow($training));
        $this->assertSame(100.0, $this->summaryRow($training)['Nilai Pretest (0-100)']);
        $this->assertArrayNotHasKey('Nilai Posttest (0-100)', $this->summaryRow($training));
    }

    public function test_training_with_both_phases_shows_the_pretest_next_to_the_posttest(): void
    {
        $training = $this->training(pretest: true, posttest: true, evaluation: true);
        $pretest = $this->quizResult($training, 'pretest', 0);
        $posttest = $this->quizResult($training, 'posttest', 100);
        $this->fillEvaluation($training);

        $this->actingAs($this->admin)->getJson(route('training.live-stats', $training))
            ->assertJson(['quizSubmitted' => 1, 'avgScore' => 100, 'pretestSubmitted' => 1, 'pretestAvg' => 0]);
        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()
            ->assertSeeInOrder([
                '<dt>Kehadiran</dt>',
                '<dt>Pretest</dt>',
                'data-training-stat="pretestSubmitted">1',
                'Rata-rata <b data-training-stat="pretestAvg">0,0</b>',
                '<dt>Posttest</dt>',
                'data-training-stat="quizSubmitted">1',
                'Rata-rata <b data-training-stat="avgScore">100,0</b>',
                '<dt>Evaluasi</dt>',
                '<strong>1</strong>',
                'Rata-rata <span class="text-nowrap"><b>4,00</b> / 5</span>',
            ], false)
            ->assertSeeInOrder(['participant-detail-label">Pretest</h6>', 'participant-detail-value">0</span>'], false)
            ->assertSee('Lembar Jawaban Pretest')->assertSee(route('training.answer-sheet', [$training, $pretest]), false);

        // Lembar jawaban tersedia untuk kedua fase, dan tidak untuk hasil pelatihan lain.
        $this->actingAs($this->admin)->get(route('training.answer-sheet', [$training, $pretest]))->assertOk()->assertSee('Lembar Jawaban Pretest: Budi Peserta');
        $this->actingAs($this->admin)->get(route('training.answer-sheet', [$training, $posttest]))->assertOk()->assertSee('Lembar Jawaban Posttest: Budi Peserta');
        $other = $this->training(pretest: true, posttest: true, evaluation: false, token: 'token_lain');
        $this->actingAs($this->admin)->get(route('training.answer-sheet', [$other, $pretest]))->assertNotFound();

        $row = $this->rekapRow($training);
        $this->assertSame(100.0, $row['Nilai Posttest (0-100)']);
        $this->assertSame(0.0, $row['Nilai Pretest (0-100)']);
        // Pretest dan posttest punya kolom yang sama, dan tanpa soal essay tidak ada kolom PG/essay.
        $columns = fn (array $row, string $label) => array_map(fn (string $heading) => str_replace($label, '', $heading), array_values(array_filter(array_keys($row), fn (string $heading) => str_contains($heading, $label))));
        $this->assertSame(['Status ', 'Nilai  (0-100)', 'Keterangan ', 'Status Pengiriman ', 'Waktu Mulai ', 'Waktu Submit '], $columns($row, 'Pretest'));
        $this->assertSame($columns($row, 'Pretest'), $columns($row, 'Posttest'));

        // Soal essay hanya di posttest: kolom PG, essay, dan nilai akhir muncul untuk posttest saja.
        TrainingQuestion::create(['training_id' => $training->id, 'type' => 'essay', 'question' => 'Jelaskan APD.', 'used_in' => 'posttest']);
        $row = $this->rekapRow($training->fresh());
        $this->assertSame(['Status ', 'Nilai  (0-100)', 'Keterangan ', 'Status Pengiriman ', 'Waktu Mulai ', 'Waktu Submit '], $columns($row, 'Pretest'));
        $this->assertSame(
            ['Status ', 'Nilai PG  (0-100)', 'Status Essay ', 'Nilai Essay  (0-100)', 'Nilai Akhir  (0-100)', 'Catatan Essay ', 'Keterangan ', 'Status Pengiriman ', 'Waktu Mulai ', 'Waktu Submit '],
            $columns($row, 'Posttest'),
        );
        $this->assertSame(100.0, $row['Nilai Akhir Posttest (0-100)']);

        $training->update(['has_evaluation' => false, 'has_pretest' => false, 'has_attendance' => false]);
        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()
            ->assertDontSee('<dt>Kehadiran</dt>', false)
            ->assertDontSee('<dt>Pretest</dt>', false)
            ->assertDontSee('<dt>Evaluasi</dt>', false)
            ->assertSee('<dt>Kuis</dt>', false)
            ->assertSee('Hasil Evaluasi Peserta');
    }

    public function test_recap_keeps_the_camera_status_when_attendance_is_not_used(): void
    {
        $this->travelTo(now()->setTime(9, 30));
        $training = $this->training(pretest: false, posttest: true, evaluation: false);
        $training->participants()->sole()->update(['camera_status' => 'partial', 'camera_on_percent' => 40]);

        // Dengan presensi: menempel di Status Kehadiran sheet Presensi tanpa
        // kolom tersendiri.
        $this->assertSame('Belum Absen (TIDAK FULL ONCAM)', $this->rekapRow($training->fresh())['Status Kehadiran']);
        $summary = $this->summaryRow($training->fresh());
        $this->assertSame(['Belum Absen', '-'], [$summary['Kehadiran'], $summary['Keterangan']]);
        $this->assertArrayNotHasKey('Status Kamera', $summary);

        // Tanpa presensi sheet Presensi dan kolom kehadiran hilang, jadi rekap kamera pelatihan daring mendapat kolom
        // sendiri di sheet depan.
        $training->update(['has_attendance' => false]);
        $this->assertNotContains('Presensi', array_keys($this->rekapSheets($training->fresh())));
        $this->assertArrayNotHasKey('Status Kehadiran', $this->rekapRow($training->fresh()));
        $summary = $this->summaryRow($training->fresh());
        $this->assertArrayNotHasKey('Kehadiran', $summary);
        $this->assertSame(['TIDAK FULL ONCAM', 'Belum posttest'], [$summary['Status Kamera'], $summary['Keterangan']]);
    }

    public function test_non_zoom_meetings_keep_off_cam_tools_without_zoom_monitoring(): void
    {
        $training = $this->training(pretest: false, posttest: false, evaluation: false);

        foreach ([
            [null, 'https://meet.google.com/abc-defg-hij', 'Google Meet'],
            ['teams', 'https://teams.microsoft.com/meet/123', 'Microsoft Teams'],
        ] as [$platform, $link, $label]) {
            $training->update(['meeting_platform' => $platform, 'meeting_link' => $link]);

            $this->actingAs($this->admin)->get(route('training.show', $training))
                ->assertOk()->assertSee('Buka '.$label)
                ->assertDontSee('Aktivitas Zoom')->assertSee('id="btnDirectManualInput"', false)
                ->assertDontSee('Ambil dari monitoring '.$label)
                ->assertSee('Pindai screenshot dengan AI')->assertDontSee('id="btnLoadMonitorCamera"', false);
            $this->get('/training/portal/token_skenario')
                ->assertOk()->assertSee('Buka Tautan '.$label)->assertSee($link);
            $this->assertStringContainsString('Tautan '.$label.': '.$link, WhatsAppService::buildInvitationMessage($training, $this->participant($training)));
        }
    }

    public function test_evaluation_only_training_guides_the_participant_to_the_form(): void
    {
        $training = $this->training(pretest: false, posttest: false, evaluation: true);
        $training->participants()->sole()->update(['attendance_status' => 'hadir']);

        // Sesi berlangsung, tapi form baru bisa diisi setelah pemateri membukanya.
        $this->assertSame(['label' => 'Menunggu pemateri', 'kind' => 'idle'], $this->participant($training)->nextStep());
        $this->actingAs($this->admin)->post(route('training.toggle-evaluation-access', $training), ['open' => '1'])->assertSessionHas('success');
        $this->assertSame(['label' => 'Isi evaluasi', 'kind' => 'action'], $this->participant($training)->nextStep());
        $this->get('/training/portal/token_skenario')->assertOk()->assertSee('Isi Form Evaluasi');
        $this->get('/training/portal/token_skenario/evaluation')->assertOk();

        $this->fillEvaluation($training);
        $this->assertSame(['label' => 'Selesai', 'kind' => 'done'], $this->participant($training)->nextStep());
        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()
            ->assertSee('<dt>Evaluasi</dt>', false)->assertSee('Terisi')->assertDontSee('Belum mengisi');
    }

    public function test_session_only_training_needs_nothing_but_attendance(): void
    {
        $training = $this->training(pretest: false, posttest: false, evaluation: false);
        $training->update(['is_attendance_active' => true]);

        $this->assertSame(['label' => 'Isi presensi', 'kind' => 'action'], $this->participant($training)->nextStep());
        $this->post('/training/portal/token_skenario/attendance', ['status' => 'hadir'])->assertSessionHas('success');
        $this->assertSame(['label' => 'Selesai', 'kind' => 'done'], $this->participant($training)->nextStep());

        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()->assertSee('Hadir')->assertSee('Daftar Peserta')->assertDontSee('Nilai</th>', false);
    }

    public function test_posttest_with_evaluation_tells_the_participant_to_fill_the_form_first(): void
    {
        $training = $this->training(pretest: false, posttest: true, evaluation: true);
        $training->participants()->sole()->update(['attendance_status' => 'hadir']);
        $this->assertSame('Menunggu pemateri', $this->participant($training)->nextStep()['label']);

        // Pemateri membuka evaluasi sebelum posttest, jadi mengisinya tidak memotong waktu posttest.
        $this->actingAs($this->admin)->post(route('training.toggle-evaluation-access', $training), ['open' => '1'])->assertSessionHas('success');
        $this->assertSame(['label' => 'Isi evaluasi', 'kind' => 'action'], $this->participant($training)->nextStep());

        $this->actingAs($this->admin)->post(route('training.toggle-quiz', $training), ['open' => '1', 'close_mode' => 'none'])->assertSessionHas('success');
        $this->assertSame(['label' => 'Isi evaluasi, lalu kerjakan kuis', 'kind' => 'action'], $this->participant($training)->nextStep());

        $this->fillEvaluation($training);
        $this->assertSame('Kerjakan kuis', $this->participant($training)->nextStep()['label']);

        $this->quizResult($training, 'posttest', 100);
        $this->assertSame(['label' => 'Selesai', 'kind' => 'done'], $this->participant($training)->nextStep());
    }

    public function test_face_to_face_training_needs_no_meeting_link(): void
    {
        $this->actingAs($this->admin)->get(route('training.create'))->assertOk()->assertSee('Platform pelatihan')->assertSee('Tatap muka');

        $this->actingAs($this->admin)->post('/training', [
            'title' => 'Pelatihan Tatap Muka', 'trainer_id' => $this->admin->id, 'training_date' => now()->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:00', 'meeting_link' => '',
            'participants' => [User::factory()->staff()->create()->id],
            'quiz' => ['pretest' => '0', 'posttest' => '0'],
        ])->assertSessionHasNoErrors();

        $training = Training::where('title', 'Pelatihan Tatap Muka')->sole();
        $this->assertNull($training->meeting_link);

        // Tidak ada tombol atau baris tautan kosong di halaman pemateri, portal peserta, dan undangan WhatsApp.
        $this->actingAs($this->admin)->get(route('training.show', $training))->assertOk()
            ->assertSee('Tatap muka')->assertDontSee('Buka Zoom');
        $this->actingAs($this->admin)->get(route('training.index'))->assertOk()->assertSee('Pelatihan Tatap Muka');
        $this->actingAs($this->admin)->get(route('training.edit', $training))->assertOk();

        $participant = $this->participant($training);
        $this->get("/training/portal/{$participant->token}")->assertOk()
            ->assertSee('diadakan tatap muka')->assertDontSee('Buka Tautan Zoom');
        $message = WhatsAppService::buildInvitationMessage($training, $participant);
        $this->assertStringNotContainsString('Link Zoom/Meeting', $message);
        $this->assertStringContainsString("WIB\n\nUntuk melakukan konfirmasi kehadiran, silakan", $message);

        // Tautan tetap bisa ditambahkan atau dihapus lewat edit.
        $payload = [
            'title' => $training->title, 'trainer_id' => $this->admin->id, 'training_date' => now()->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:00', 'status' => $training->status->value,
            'participants' => [$participant->user_id],
        ];
        $this->actingAs($this->admin)->put(route('training.update', $training), [...$payload, 'meeting_link' => 'https://zoom.us/j/123'])->assertSessionHasNoErrors();
        $this->assertSame('https://zoom.us/j/123', $training->fresh()->meeting_link);
        $this->get("/training/portal/{$participant->token}")->assertOk()->assertSee('Buka Tautan Zoom');
    }

    public function test_invitation_mentions_only_what_the_training_has(): void
    {
        $message = fn (bool $pretest, bool $posttest, bool $evaluation, string $token) => WhatsAppService::buildInvitationMessage(
            $training = $this->training($pretest, $posttest, $evaluation, $token), $this->participant($training),
        );

        $this->assertStringContainsString('Untuk melakukan konfirmasi kehadiran dan pengerjaan kuis evaluasi, silakan', $message(false, true, false, 'wa_1'));
        $this->assertStringContainsString('Untuk melakukan konfirmasi kehadiran dan pengerjaan pretest, silakan', $message(true, false, false, 'wa_2'));
        $this->assertStringContainsString('konfirmasi kehadiran, pengerjaan pretest dan posttest dan pengisian form evaluasi, silakan', $message(true, true, true, 'wa_3'));
        $this->assertStringContainsString('Untuk melakukan konfirmasi kehadiran dan pengisian form evaluasi, silakan', $message(false, false, true, 'wa_4'));
        $this->assertStringContainsString('Untuk melakukan konfirmasi kehadiran, silakan', $message(false, false, false, 'wa_5'));
    }
}
