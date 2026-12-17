<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Models\Training;
use App\Models\TrainingEvaluationQuestion;
use App\Models\TrainingParticipant;
use App\Models\TrainingPortalOpen;
use App\Models\TrainingQuestion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\ReadsTrainingRekap;
use Tests\TestCase;

/**
 * The recap shows, for pretest, posttest and the evaluation form, when the participant opened the page they then
 * submitted (Waktu Mulai) next to when they submitted it (Waktu Submit), so a trainer can tell the two apart.
 */
class TrainingStepStartTimeTest extends TestCase
{
    use ReadsTrainingRekap;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private const DAY = '2026-12-17';

    private const PORTAL = '/training/portal/token_mulai';

    private User $admin;

    private Training $training;

    private TrainingQuestion $question;

    private TrainingParticipant $participant;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::DAY.' 08:00:00');
        $this->admin = User::where('username', 'admin')->sole();
        $this->training = Training::create([
            'title' => 'Pelatihan Waktu Mulai', 'trainer_id' => $this->admin->id, 'training_date' => self::DAY,
            'start_time' => '09:00', 'end_time' => '15:00', 'status' => TrainingStatus::Ongoing, 'setup_completed_at' => now(),
            'has_pretest' => true, 'has_posttest' => true, 'has_evaluation' => false,
            'is_pretest_active' => true, 'is_quiz_active' => true,
        ]);
        $this->question = TrainingQuestion::create([
            'training_id' => $this->training->id, 'type' => 'multiple_choice', 'question' => 'APD utama?',
            'option_a' => 'Helm', 'option_b' => 'Topi', 'correct_answer' => 'a',
        ]);
        $this->participant = TrainingParticipant::create([
            'training_id' => $this->training->id, 'user_id' => User::factory()->staff()->create(['nama_lengkap' => 'Budi Peserta'])->id,
            'token' => 'token_mulai', 'attendance_status' => 'hadir',
        ]);
    }

    /** The participant opens a portal page on their phone at the given time. */
    private function visit(string $time, string $path = '', string $portal = self::PORTAL): TestResponse
    {
        Carbon::setTestNow(self::DAY.' '.$time);

        return $this->withHeaders(['User-Agent' => self::PHONE])->get($portal.$path);
    }

    /**
     * The participant submits the quiz at the given time; the browser then lands on the result page.
     *
     * @param  array<string, mixed>  $extra
     */
    private function submitQuiz(string $time, string $phase, string $answer = 'a', array $extra = []): void
    {
        Carbon::setTestNow(self::DAY.' '.$time);
        $path = $phase === Training::PHASE_PRETEST ? '/pretest' : '/quiz';
        $result = self::PORTAL.($phase === Training::PHASE_PRETEST ? '/pretest/result' : '/result');

        $this->withHeaders(['User-Agent' => self::PHONE])
            ->post(self::PORTAL.$path, ['answers' => [$this->question->id => $answer], ...$extra])
            ->assertRedirect($result);
        $this->get($result)->assertOk();
    }

    /**
     * Budi's start and submit time for a phase in the recap's detail sheet.
     *
     * @return array{0: string, 1: string}
     */
    private function times(string $label, string $name = 'Budi Peserta'): array
    {
        $row = $this->rekapDetailRows($this->training->fresh())[$name];

        return [$row["Waktu Mulai {$label}"], $row["Waktu Submit {$label}"]];
    }

    public function test_recap_shows_when_each_step_was_opened_next_to_when_it_was_submitted(): void
    {
        $this->training->update(['has_evaluation' => true, 'is_evaluation_active' => true]);
        $answers = $this->training->evaluationQuestions()->get()->mapWithKeys(fn (TrainingEvaluationQuestion $question) => [
            $question->id => match ($question->type) {
                TrainingEvaluationQuestion::TYPE_SCALE => 4,
                TrainingEvaluationQuestion::TYPE_CHOICE => $question->options[0],
                default => 'Materinya jelas.',
            },
        ])->all();

        // Tono opens the pretest but never submits it; Sari never opens anything.
        TrainingParticipant::create([
            'training_id' => $this->training->id, 'user_id' => User::factory()->staff()->create(['nama_lengkap' => 'Tono Peserta'])->id,
            'token' => 'token_tono', 'attendance_status' => 'hadir',
        ]);
        TrainingParticipant::create([
            'training_id' => $this->training->id, 'user_id' => User::factory()->staff()->create(['nama_lengkap' => 'Sari Peserta'])->id,
            'token' => 'token_sari', 'attendance_status' => 'hadir',
        ]);
        $this->visit('09:02:00', '/pretest', '/training/portal/token_tono')->assertOk();

        $this->visit('09:00:00')->assertOk();
        $this->visit('09:01:00', '/pretest')->assertOk();
        $this->submitQuiz('09:08:00', Training::PHASE_PRETEST);

        $this->visit('10:00:00', '/evaluation')->assertOk();
        Carbon::setTestNow(self::DAY.' 10:04:00');
        $this->post(self::PORTAL.'/evaluation', ['answers' => $answers])->assertSessionHas('success');

        $this->visit('10:05:00', '/quiz')->assertOk();
        $this->submitQuiz('10:21:00', Training::PHASE_POSTTEST);

        $this->assertSame(['17-12-2026 09:01', '17-12-2026 09:08'], $this->times('Pretest'));
        $this->assertSame(['17-12-2026 10:05', '17-12-2026 10:21'], $this->times('Posttest'));
        // A start time belongs to a submission: opening the page alone does not fill it.
        $this->assertSame(['-', '-'], $this->times('Pretest', 'Tono Peserta'));
        $this->assertSame(['-', '-'], $this->times('Pretest', 'Sari Peserta'));

        $sheets = $this->rekapSheets($this->training->fresh());
        $pretest = $sheets['Hasil Pretest']->headings();
        $this->assertSame(['Waktu Mulai Pretest', 'Waktu Submit Pretest'], array_slice($pretest, -2));

        // The evaluation sheet uses the same two terms instead of the ambiguous "Waktu Isi".
        $headings = $sheets['Evaluasi']->headings();
        $this->assertSame(['Materi', 'Waktu Mulai Evaluasi', 'Waktu Submit Evaluasi'], array_slice($headings, 8, 3));
        $rows = $sheets['Evaluasi']->array();
        $this->assertCount(1, $rows);
        $evaluation = array_combine($headings, $rows[0]);
        $this->assertSame(['17-12-2026 10:00', '17-12-2026 10:04'], [$evaluation['Waktu Mulai Evaluasi'], $evaluation['Waktu Submit Evaluasi']]);
    }

    public function test_a_reload_keeps_the_start_time_and_a_redo_after_a_reset_gets_its_own(): void
    {
        // The phone reloads the quiz page mid-attempt: the attempt still started at the first open.
        $this->visit('09:00:00', '/pretest')->assertOk();
        $this->visit('09:03:00', '/pretest')->assertOk();
        $this->submitQuiz('09:10:00', Training::PHASE_PRETEST);
        $this->assertSame(['17-12-2026 09:00', '17-12-2026 09:10'], $this->times('Pretest'));

        // The trainer resets the result and the participant redoes it in the afternoon.
        $this->actingAs($this->admin)->post(route('training.reset-quiz', [$this->training, $this->participant]))->assertSessionHas('success');
        $this->actingAsGuest();
        $this->assertSame(['-', '-'], $this->times('Pretest'));

        $this->visit('13:00:00')->assertOk();
        $this->visit('13:01:00', '/pretest')->assertOk();
        $this->submitQuiz('13:09:00', Training::PHASE_PRETEST);
        $this->assertSame(['17-12-2026 13:01', '17-12-2026 13:09'], $this->times('Pretest'));
    }

    public function test_start_time_belongs_to_the_attempt_whose_score_is_kept(): void
    {
        $this->training->update(['pretest_max_attempts' => 2, 'quiz_max_attempts' => 2]);

        // Pretest: the second attempt scores lower, so the first attempt's score and times stay.
        $this->visit('09:00:00', '/pretest')->assertOk();
        $this->submitQuiz('09:10:00', Training::PHASE_PRETEST, 'a');
        $this->visit('09:20:00', '/pretest/retake')->assertRedirect(self::PORTAL.'/pretest');
        $this->visit('09:20:00', '/pretest')->assertOk();
        $this->submitQuiz('09:30:00', Training::PHASE_PRETEST, 'b');
        $this->assertSame(['17-12-2026 09:00', '17-12-2026 09:10'], $this->times('Pretest'));

        // Posttest: the second attempt scores higher, so its own start and submit time are shown.
        $this->visit('10:00:00', '/quiz')->assertOk();
        $this->submitQuiz('10:10:00', Training::PHASE_POSTTEST, 'b');
        $this->visit('10:20:00', '/retake')->assertRedirect(self::PORTAL.'/quiz');
        $this->visit('10:20:00', '/quiz')->assertOk();
        $this->submitQuiz('10:30:00', Training::PHASE_POSTTEST, 'a');
        $this->assertSame(['17-12-2026 10:20', '17-12-2026 10:30'], $this->times('Posttest'));
    }

    public function test_the_start_button_time_is_used_when_the_page_open_was_not_recorded(): void
    {
        $activity = fn (string $startedAt) => ['quiz_activity' => json_encode([
            'acceptedAt' => Carbon::parse(self::DAY.' '.$startedAt)->getTimestampMs() - 5000,
            'startedAt' => Carbon::parse(self::DAY.' '.$startedAt)->getTimestampMs(),
            'periods' => [],
        ])];

        // The participant works on a device where the trainer is signed in, so the page open is not recorded as theirs.
        $this->actingAs($this->admin);
        $this->visit('09:00:00', '/pretest')->assertOk();
        $this->submitQuiz('09:10:00', Training::PHASE_PRETEST, 'a', $activity('09:02:00'));
        $this->assertSame(0, TrainingPortalOpen::count());
        $this->assertSame(['17-12-2026 09:02', '17-12-2026 09:10'], $this->times('Pretest'));

        // A device clock that is ahead of the submission is clearly wrong and is not shown.
        $this->visit('10:00:00', '/quiz')->assertOk();
        $this->submitQuiz('10:10:00', Training::PHASE_POSTTEST, 'a', $activity('10:40:00'));
        $this->assertSame(['-', '17-12-2026 10:10'], $this->times('Posttest'));
    }
}
