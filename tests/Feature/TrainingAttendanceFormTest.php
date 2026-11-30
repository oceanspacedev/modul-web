<?php

namespace Tests\Feature;

use App\Exports\TrainingRekapExport;
use App\Models\Training;
use App\Models\TrainingEvaluationQuestion;
use App\Models\TrainingParticipant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Form presensi kustom: pemateri menyusun kolom presensi (foto, teks, pilihan) dengan penyusun yang sama seperti form
 * evaluasi, peserta mengisinya saat menyatakan hadir, dan pelatihan tanpa kolom tetap memakai foto bukti lama.
 */
class TrainingAttendanceFormTest extends TestCase
{
    private User $admin;

    private Training $training;

    private TrainingParticipant $participant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->training = Training::create([
            'title' => 'Pelatihan Presensi Kustom',
            'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'status' => 'scheduled',
            'has_attendance' => true,
            'has_evaluation' => false,
            'is_attendance_active' => true,
            'require_attendance_proof' => false,
        ]);
        $this->participant = TrainingParticipant::createFor($this->training, User::factory()->staff()->create(['nama_lengkap' => 'Sinta'])->id);
    }

    /**
     * @return array{photo: TrainingEvaluationQuestion, text: TrainingEvaluationQuestion, choice: TrainingEvaluationQuestion}
     */
    private function addFields(?Training $training = null): array
    {
        $training ??= $this->training;

        return [
            'photo' => $training->attendanceFields()->create(['type' => 'photo', 'question' => 'Foto di lokasi', 'is_required' => true, 'position' => 1]),
            'text' => $training->attendanceFields()->create(['type' => 'text', 'question' => 'Nama toko', 'is_required' => true, 'position' => 2]),
            'choice' => $training->attendanceFields()->create(['type' => 'choice', 'question' => 'Sesi', 'options' => ['Pagi', 'Siang'], 'is_required' => false, 'position' => 3]),
        ];
    }

    private function portal(string $action = ''): string
    {
        return '/training/portal/'.$this->participant->token.$action;
    }

    public function test_admin_builds_attendance_form_with_photo_text_and_choice_fields(): void
    {
        $this->actingAs($this->admin)->get(route('training.attendance-form.index', $this->training))
            ->assertOk()->assertSee('Kolom Form Presensi')->assertSee('Belum ada kolom presensi')
            // Tipe isian presensi: foto, teks, pilihan; skala hanya untuk evaluasi.
            ->assertSee('<option value="photo">Foto</option>', false)
            ->assertDontSee('<option value="scale">', false);

        $store = route('training.attendance-form.store', $this->training);
        $this->actingAs($this->admin)->post($store, ['type' => 'photo', 'question' => 'Foto di lokasi', 'is_required' => '1'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post($store, ['type' => 'text', 'question' => 'Nama toko', 'is_required' => '1'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post($store, ['type' => 'choice', 'question' => 'Sesi', 'options' => "Pagi\nSiang"])->assertSessionHas('success');
        $this->actingAs($this->admin)->post($store, ['type' => 'scale', 'question' => 'Skala'])->assertSessionHasErrors('type');

        $fields = $this->training->attendanceFields()->get();
        $this->assertSame(['photo', 'text', 'choice'], $fields->pluck('type')->all());
        $this->assertSame([1, 2, 3], $fields->pluck('position')->all());
        $this->assertSame(['Pagi', 'Siang'], $fields[2]->options);
        $this->assertSame(['attendance'], $fields->pluck('form')->unique()->values()->all());
        // Kolom presensi tidak ikut form evaluasi.
        $this->assertSame(0, $this->training->evaluationQuestions()->count());
        $this->assertTrue($this->training->fresh()->hasAttendanceForm());

        // Urutkan, ubah, dan hapus memakai penyusun yang sama.
        $this->actingAs($this->admin)->post(route('training.attendance-form.move', [$this->training, $fields[2]]), ['direction' => 'up']);
        $this->assertSame(['photo', 'choice', 'text'], $this->training->attendanceFields()->pluck('type')->all());
        $this->actingAs($this->admin)->put(route('training.attendance-form.update', [$this->training, $fields[1]]), ['type' => 'text', 'question' => 'Nama outlet'])
            ->assertSessionHas('success');
        $this->assertSame('Nama outlet', $fields[1]->fresh()->question);
        $this->actingAs($this->admin)->delete(route('training.attendance-form.destroy', [$this->training, $fields[0]]))->assertSessionHas('success');
        $this->assertSame(2, $this->training->attendanceFields()->count());
    }

    public function test_evaluation_and_attendance_builders_cannot_edit_each_others_questions(): void
    {
        $field = $this->addFields()['text'];
        $question = $this->training->evaluationQuestions()->create(['type' => 'scale', 'question' => 'Puas?', 'position' => 1]);

        $this->actingAs($this->admin)->put(route('training.evaluation.update', [$this->training, $field]), ['type' => 'text', 'question' => 'X'])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('training.attendance-form.destroy', [$this->training, $question]))->assertNotFound();
        $this->assertSame('Nama toko', $field->fresh()->question);
        $this->assertNotNull($question->fresh());

        $other = Training::create(['title' => 'Lain', 'trainer_id' => $this->admin->id, 'training_date' => now()->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'scheduled']);
        $this->actingAs($this->admin)->delete(route('training.attendance-form.destroy', [$other, $field]))->assertNotFound();
    }

    public function test_default_template_and_copy_from_another_training(): void
    {
        $this->actingAs($this->admin)->post(route('training.attendance-form.defaults', $this->training))->assertSessionHas('success');
        $default = $this->training->attendanceFields()->sole();
        $this->assertSame([TrainingEvaluationQuestion::TYPE_PHOTO, true], [$default->type, $default->is_required]);
        // Template bawaan hanya untuk form yang masih kosong.
        $this->actingAs($this->admin)->post(route('training.attendance-form.defaults', $this->training))->assertSessionHas('error');

        $source = Training::create(['title' => 'Sumber', 'trainer_id' => $this->admin->id, 'training_date' => now()->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'scheduled', 'has_attendance' => true]);
        $this->addFields($source);
        $source->evaluationQuestions()->create(['type' => 'scale', 'question' => 'Tidak ikut disalin', 'position' => 1]);

        $this->actingAs($this->admin)->get(route('training.attendance-form.index', $this->training))->assertSee('Sumber')->assertSee('3 kolom');
        $this->actingAs($this->admin)->post(route('training.attendance-form.copy', $this->training), ['source_training_id' => $source->id, 'mode' => 'replace'])
            ->assertSessionHas('success');

        $this->assertSame(['Foto di lokasi', 'Nama toko', 'Sesi'], $this->training->attendanceFields()->pluck('question')->all());
        $this->assertSame(0, $this->training->evaluationQuestions()->count());
    }

    public function test_long_choice_list_is_searchable_in_attendance_form(): void
    {
        $stores = array_map(fn (int $number) => 'Complete Selular Toko '.$number, range(1, 21));
        $field = $this->training->attendanceFields()->create(['type' => 'choice', 'question' => 'Asal toko', 'options' => $stores, 'is_required' => true, 'position' => 1]);

        $page = $this->get($this->portal())->assertOk()
            ->assertSee('Ketik untuk mencari...')
            ->assertSee('value="Complete Selular Toko 21"', false);
        $this->assertSame(21, substr_count($page->getContent(), 'name="answers['.$field->id.']"'));

        // Jawaban yang ditolak tidak ditampilkan sebagai "Dipilih" saat form dirender ulang.
        $rejected = $this->from($this->portal())->followingRedirects()
            ->post($this->portal('/attendance'), ['status' => 'hadir', 'answers' => [$field->id => 'Toko Palsu']])->getContent();
        $this->assertStringNotContainsString('Toko Palsu', $rejected);
        $this->assertMatchesRegularExpression('/data-choice-search-selected\s+hidden/', $rejected);
        $this->assertNotSame('hadir', $this->participant->fresh()->attendance_status);

        // Form yang dibangun ulang saat presensi dibuka live juga punya kotak info foto yang bisa disembunyikan.
        $this->assertStringContainsString('id="proofInfoBox"', $page->getContent());

        $this->post($this->portal('/attendance'), ['status' => 'hadir', 'answers' => [$field->id => $stores[20]]])->assertSessionHasNoErrors();
        $this->assertSame([(string) $field->id => $stores[20]], $this->participant->fresh()->attendance_answers);
    }

    public function test_participant_fills_custom_attendance_form(): void
    {
        $fields = $this->addFields();

        $this->get($this->portal())->assertOk()
            ->assertSee('Foto di lokasi')->assertSee('Nama toko')
            ->assertSee('name="answers['.$fields['photo']->id.']"', false)
            ->assertSee('name="answers['.$fields['choice']->id.']"', false)
            // Kotak foto bukti lama tidak dirender lagi.
            ->assertDontSee('id="proofFieldWrapper"', false);

        // Kolom wajib (foto dan teks) harus diisi; pilihan harus salah satu opsi.
        $this->post($this->portal('/attendance'), ['status' => 'hadir', 'answers' => [$fields['choice']->id => 'Malam']])
            ->assertSessionHasErrors(['answers.'.$fields['photo']->id, 'answers.'.$fields['text']->id, 'answers.'.$fields['choice']->id]);
        $this->post($this->portal('/attendance'), ['status' => 'hadir', 'answers' => [
            $fields['photo']->id => UploadedFile::fake()->create('bukan-foto.pdf', 10, 'application/pdf'),
            $fields['text']->id => 'Toko A',
        ]])->assertSessionHasErrors(['answers.'.$fields['photo']->id]);
        $this->assertSame('pending', $this->participant->fresh()->attendance_status);

        $this->post($this->portal('/attendance'), ['status' => 'hadir', 'answers' => [
            $fields['photo']->id => UploadedFile::fake()->image('lokasi.jpg', 800, 600),
            $fields['text']->id => '  Toko Maju  ',
            $fields['choice']->id => 'Siang',
        ]])->assertSessionHas('success');

        $participant = $this->participant->fresh();
        $this->assertSame('hadir', $participant->attendance_status);
        $this->assertNotNull($participant->attended_at);
        $this->assertNull($participant->attendance_proof);
        $this->assertSame('Toko Maju', $participant->attendanceAnswerTo($fields['text']));
        $this->assertSame('Siang', $participant->attendanceAnswerTo($fields['choice']));
        $photo = $participant->attendanceAnswerTo($fields['photo']);
        $this->assertStringStartsWith('attendance_proofs/', $photo);
        Storage::disk('public')->assertExists($photo);

        // Isiannya tampil lagi di portal peserta dan di detail pelatihan.
        $this->get($this->portal())->assertSee('Toko Maju')->assertSee('Siang');
        $this->actingAs($this->admin)->get(route('training.show', $this->training))->assertOk()
            ->assertSee('Toko Maju')->assertSee('Lihat foto')->assertSee('Kelola kolom (3)');
    }

    public function test_not_attending_with_custom_form_only_needs_a_reason(): void
    {
        $this->addFields();

        $this->post($this->portal('/attendance'), ['status' => 'tidak_hadir', 'notes' => 'Sakit'])->assertSessionHas('success');

        $participant = $this->participant->fresh();
        $this->assertSame(['tidak_hadir', 'Sakit', null], [$participant->attendance_status, $participant->attendance_notes, $participant->attendance_answers]);
    }

    public function test_optional_only_form_records_an_empty_submission(): void
    {
        $this->training->attendanceFields()->create(['type' => 'text', 'question' => 'Catatan', 'is_required' => false, 'position' => 1]);

        $this->post($this->portal('/attendance'), ['status' => 'hadir'])->assertSessionHas('success');

        $participant = $this->participant->fresh();
        $this->assertSame(['hadir', []], [$participant->attendance_status, $participant->attendance_answers]);
    }

    public function test_training_without_fields_keeps_the_old_photo_proof_flow(): void
    {
        $this->training->update(['require_attendance_proof' => true]);
        $this->assertFalse($this->training->fresh()->hasAttendanceForm());

        $this->get($this->portal())->assertSee('id="proofFieldWrapper"', false);
        $this->post($this->portal('/attendance'), ['status' => 'hadir'])->assertSessionHasErrors('attendance_proof');
        $this->post($this->portal('/attendance'), ['status' => 'hadir', 'attendance_proof' => UploadedFile::fake()->image('bukti.png')])
            ->assertSessionHas('success');

        $participant = $this->participant->fresh();
        $this->assertSame('hadir', $participant->attendance_status);
        Storage::disk('public')->assertExists($participant->attendance_proof);
        $this->assertNull($participant->attendance_answers);
    }

    public function test_old_photo_proof_stays_visible_after_the_form_is_customised(): void
    {
        Storage::disk('public')->put('attendance_proofs/lama.png', 'foto lama');
        $this->participant->update(['attendance_status' => 'hadir', 'attended_at' => now(), 'attendance_proof' => 'attendance_proofs/lama.png']);

        $this->addFields();

        $this->get($this->portal())->assertSee('attendance_proofs/lama.png');
        $this->actingAs($this->admin)->get(route('training.show', $this->training))->assertSee('Lihat bukti');
        Storage::disk('public')->assertExists('attendance_proofs/lama.png');
    }

    public function test_type_cannot_change_once_participants_answered(): void
    {
        $fields = $this->addFields();
        $this->participant->update(['attendance_status' => 'hadir', 'attendance_answers' => [$fields['text']->id => 'Toko A']]);

        $this->actingAs($this->admin)->put(route('training.attendance-form.update', [$this->training, $fields['text']]), ['type' => 'photo', 'question' => 'Nama toko'])
            ->assertSessionHasErrors('type');
        $this->assertSame('text', $fields['text']->fresh()->type);
    }

    public function test_reset_attendance_removes_custom_answers_and_photos(): void
    {
        $fields = $this->addFields();
        Storage::disk('public')->put('attendance_proofs/baru.jpg', 'foto');
        $this->participant->update([
            'attendance_status' => 'hadir', 'attended_at' => now(),
            'attendance_answers' => [$fields['photo']->id => 'attendance_proofs/baru.jpg', $fields['text']->id => 'Toko A'],
        ]);

        $this->actingAs($this->admin)->post(route('training.reset-attendance', [$this->training, $this->participant]))->assertSessionHas('success');

        $participant = $this->participant->fresh();
        $this->assertSame(['pending', null], [$participant->attendance_status, $participant->attendance_answers]);
        Storage::disk('public')->assertMissing('attendance_proofs/baru.jpg');
    }

    public function test_recap_export_lists_custom_attendance_columns(): void
    {
        $fields = $this->addFields();
        $this->participant->update([
            'attendance_status' => 'hadir', 'attended_at' => now(),
            'attendance_answers' => [$fields['photo']->id => 'attendance_proofs/baru.jpg', $fields['text']->id => 'Toko A'],
        ]);
        $this->training->load(['trainer', 'participants.user.divisi', 'participants.quizResult', 'participants.pretestResult']);

        Storage::disk('local')->put('rekap.xlsx', Excel::raw(new TrainingRekapExport($this->training), ExcelFormat::XLSX));
        $sheet = IOFactory::load(Storage::disk('local')->path('rekap.xlsx'))->getSheet(0);

        $heading = TrainingRekapExport::HEADING_ROW;
        $row = TrainingRekapExport::DATA_START;
        $column = fn (string $title) => collect(range(1, 40))->first(fn (int $c) => $sheet->getCell([$c, $heading])->getValue() === $title);

        $this->assertNotNull($column('Presensi: Foto di lokasi'));
        $this->assertSame('Toko A', $sheet->getCell([$column('Presensi: Nama toko'), $row])->getValue());
        $this->assertSame('-', $sheet->getCell([$column('Presensi: Sesi'), $row])->getValue());
        // Foto ditulis sebagai tautan pendek, sama seperti bukti presensi lama.
        $photo = $sheet->getCell([$column('Presensi: Foto di lokasi'), $row]);
        $this->assertSame('Lihat bukti', $photo->getValue());
        $this->assertStringContainsString('attendance_proofs/baru.jpg', $photo->getHyperlink()->getUrl());
    }
}
