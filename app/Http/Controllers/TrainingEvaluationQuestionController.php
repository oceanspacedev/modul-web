<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingEvaluationQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penyusun form pelatihan: kelola pertanyaan form evaluasi atau kolom form presensi sebuah pelatihan (tambah, ubah,
 * hapus, urutkan, template bawaan, salin dari pelatihan lain). Form yang diatur ditentukan default rute "form"
 * (TrainingEvaluationQuestion::FORM_*); kedua form berbagi tabel, aturan, dan tampilan yang sama.
 */
#[Authorize('update', 'training')]
class TrainingEvaluationQuestionController extends Controller
{
    /** Batas panjang isian "Pilihan jawaban" secara keseluruhan (semua baris), longgar untuk MAX_OPTIONS opsi. */
    private const OPTIONS_TEXT_MAX = 50000;

    /** Pelatihan sumber yang ditawarkan di dialog salin, terbaru dulu. */
    private const COPY_SOURCES_SHOWN = 200;

    public function index(Request $request, Training $training): View
    {
        $form = $this->form($request);
        $questions = $training->questionsOfForm($form)->get();
        $relation = $this->relationName($form);

        $copySources = Training::query()
            ->whereKeyNot($training->id)
            ->whereHas($relation)
            ->withCount([$relation.' as form_questions_count'])
            ->latest('training_date')
            ->latest('id')
            ->limit(self::COPY_SOURCES_SHOWN)
            ->get(['id', 'title', 'training_date']);

        $attendance = $form === TrainingEvaluationQuestion::FORM_ATTENDANCE;

        return view('training.evaluation.index', [
            'title' => ($attendance ? 'Kolom Presensi: ' : 'Pertanyaan Evaluasi: ').$training->title,
            'active' => 'training',
            'training' => $training,
            'form' => $form,
            'routePrefix' => $this->routePrefix($form),
            'types' => TrainingEvaluationQuestion::typesFor($form),
            'questions' => $questions,
            'sectionNames' => $questions->pluck('section')->filter(fn ($section) => filled($section))->unique(strict: true)->values(),
            'answerCount' => $this->answerCount($training, $form),
            'copySources' => $copySources,
        ]);
    }

    public function store(Request $request, Training $training): RedirectResponse
    {
        $form = $this->form($request);

        $training->questionsOfForm($form)->create([
            ...$this->questionData($request, $form),
            'position' => (int) $training->questionsOfForm($form)->max('position') + 1,
        ]);

        return back()->with('success', $this->noun($form).' ditambahkan.');
    }

    public function update(Request $request, Training $training, TrainingEvaluationQuestion $formQuestion): RedirectResponse
    {
        $form = $this->formOf($request, $formQuestion);
        $data = $this->questionData($request, $form);

        // Jawaban yang sudah masuk disimpan sesuai tipe lamanya, jadi tipe tidak boleh berganti setelah ada jawaban.
        if ($data['type'] !== $formQuestion->type && $this->answerCount($training, $form) > 0) {
            throw ValidationException::withMessages([
                'type' => 'Tipe tidak bisa diubah karena sudah ada peserta yang mengisi. Hapus pertanyaan ini lalu buat yang baru.',
            ]);
        }

        $formQuestion->update($data);

        return back()->with('success', $this->noun($form).' diperbarui.');
    }

    /**
     * Geser pertanyaan satu langkah ke atas/bawah dengan menukar urutannya dengan tetangganya.
     */
    public function move(Request $request, Training $training, TrainingEvaluationQuestion $formQuestion): RedirectResponse
    {
        $form = $this->formOf($request, $formQuestion);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        $ids = $training->questionsOfForm($form)->pluck('id')->all();
        $index = array_search($formQuestion->id, $ids, true);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index !== false && isset($ids[$swap])) {
            [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
            foreach ($ids as $position => $id) {
                TrainingEvaluationQuestion::whereKey($id)->update(['position' => $position + 1]);
            }
        }

        return back();
    }

    public function destroy(Request $request, Training $training, TrainingEvaluationQuestion $formQuestion): RedirectResponse
    {
        $form = $this->formOf($request, $formQuestion);
        $formQuestion->delete();

        return back()->with('success', $this->noun($form).' dihapus.');
    }

    /**
     * Isi form yang masih kosong dengan template bawaan.
     */
    public function addDefaults(Request $request, Training $training): RedirectResponse
    {
        $form = $this->form($request);

        if ($training->questionsOfForm($form)->exists()) {
            return back()->with('error', 'Template bawaan hanya bisa dipakai saat form masih kosong.');
        }

        if ($form === TrainingEvaluationQuestion::FORM_ATTENDANCE) {
            $training->addDefaultAttendanceFields();
        } else {
            $training->addDefaultEvaluationQuestions();
        }

        return back()->with('success', $this->noun($form).' bawaan ditambahkan. Silakan sesuaikan.');
    }

    /**
     * Salin pertanyaan evaluasi dari pelatihan lain supaya form yang sama tidak perlu diketik ulang.
     * "replace" mengganti seluruh pertanyaan (hanya selama belum ada yang mengisi), "append" menambahkannya di akhir.
     */
    public function copyFrom(Request $request, Training $training): RedirectResponse
    {
        $form = $this->form($request);
        $relation = $this->relationName($form);
        $validated = $request->validate([
            'source_training_id' => ['required', 'integer', Rule::exists('trainings', 'id'), Rule::notIn([$training->id])],
            'mode' => ['required', Rule::in(['replace', 'append'])],
        ], [
            'source_training_id.required' => 'Pilih pelatihan sumber.',
            'source_training_id.exists' => 'Pelatihan sumber tidak ditemukan.',
            'source_training_id.not_in' => 'Pilih pelatihan lain sebagai sumber.',
        ]);

        $source = Training::with($relation)->findOrFail($validated['source_training_id']);
        $sourceQuestions = $source->getRelation($relation);

        if ($sourceQuestions->isEmpty()) {
            return back()->with('error', 'Pelatihan sumber belum punya '.strtolower($this->noun($form)).'.');
        }

        $replace = $validated['mode'] === 'replace';
        if ($replace && $this->answerCount($training, $form) > 0) {
            return back()->with('error', 'Isian tidak bisa diganti karena sudah ada peserta yang mengisi. Pilih "Tambahkan di akhir".');
        }

        DB::transaction(function () use ($training, $sourceQuestions, $replace, $form) {
            if ($replace) {
                $training->questionsOfForm($form)->delete();
            }

            $position = $replace ? 0 : (int) $training->questionsOfForm($form)->max('position');

            foreach ($sourceQuestions as $question) {
                $training->questionsOfForm($form)->create([
                    ...$question->only(['section', 'type', 'question', 'low_label', 'high_label', 'options', 'is_required']),
                    'position' => ++$position,
                ]);
            }
        });

        return back()->with('success', $sourceQuestions->count().' '.strtolower($this->noun($form)).' disalin dari "'.$source->title.'".');
    }

    /**
     * Form yang sedang diatur, dari default rute "form".
     */
    private function form(Request $request): string
    {
        return $request->route('form') === TrainingEvaluationQuestion::FORM_ATTENDANCE
            ? TrainingEvaluationQuestion::FORM_ATTENDANCE
            : TrainingEvaluationQuestion::FORM_EVALUATION;
    }

    /**
     * Form rute ini, dan pastikan pertanyaannya memang milik form itu (kolom presensi tidak bisa diubah lewat alamat
     * pertanyaan evaluasi, dan sebaliknya).
     */
    private function formOf(Request $request, TrainingEvaluationQuestion $question): string
    {
        $form = $this->form($request);
        abort_unless($question->form === $form, 404);

        return $form;
    }

    private function relationName(string $form): string
    {
        return $form === TrainingEvaluationQuestion::FORM_ATTENDANCE ? 'attendanceFields' : 'evaluationQuestions';
    }

    private function routePrefix(string $form): string
    {
        return $form === TrainingEvaluationQuestion::FORM_ATTENDANCE ? 'training.attendance-form.' : 'training.evaluation.';
    }

    private function noun(string $form): string
    {
        return $form === TrainingEvaluationQuestion::FORM_ATTENDANCE ? 'Kolom presensi' : 'Pertanyaan evaluasi';
    }

    /**
     * Banyaknya peserta yang sudah mengisi form ini.
     */
    private function answerCount(Training $training, string $form): int
    {
        return $form === TrainingEvaluationQuestion::FORM_ATTENDANCE
            ? $training->participants()->whereNotNull('attendance_answers')->count()
            : $training->evaluations()->count();
    }

    /**
     * Kolom pertanyaan dari form tambah/ubah. Label skala hanya disimpan untuk skala, opsi hanya untuk pilihan.
     *
     * @return array<string, mixed>
     */
    private function questionData(Request $request, string $form): array
    {
        $validated = $request->validate([
            'section' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(TrainingEvaluationQuestion::typesFor($form)))],
            'question' => ['required', 'string', 'max:500'],
            'low_label' => ['nullable', 'string', 'max:60'],
            'high_label' => ['nullable', 'string', 'max:60'],
            'options' => ['nullable', 'string', 'max:'.self::OPTIONS_TEXT_MAX],
            'is_required' => ['nullable', 'boolean'],
        ], [
            'question.required' => 'Tulis pertanyaannya.',
            'type.in' => 'Tipe isian ini tidak tersedia untuk form ini.',
        ]);

        $type = $validated['type'];
        $options = null;

        if ($type === TrainingEvaluationQuestion::TYPE_CHOICE) {
            // Satu opsi per baris; baris kosong dan duplikat persis dibuang. Tiap baris dirapikan dengan cara yang
            // sama seperti kiriman peserta (termasuk spasi tak terlihat dari hasil tempel), supaya opsi yang tersimpan
            // selalu cocok dengan nilai yang dikirim saat peserta memilihnya.
            $options = collect(preg_split('/\R/u', (string) ($validated['options'] ?? '')))
                ->map(fn (string $option) => Str::trim($option))
                ->filter(fn (string $option) => $option !== '')
                ->unique(strict: true)->values()->all();

            if (count($options) < 2 || count($options) > TrainingEvaluationQuestion::MAX_OPTIONS) {
                throw ValidationException::withMessages([
                    'options' => 'Tulis 2 sampai '.TrainingEvaluationQuestion::MAX_OPTIONS.' pilihan, satu per baris.',
                ]);
            }
        }

        $isScale = $type === TrainingEvaluationQuestion::TYPE_SCALE;

        return [
            'section' => filled($validated['section'] ?? null) ? trim($validated['section']) : null,
            'type' => $type,
            'question' => trim($validated['question']),
            'low_label' => $isScale ? ($validated['low_label'] ?? null) : null,
            'high_label' => $isScale ? ($validated['high_label'] ?? null) : null,
            'options' => $options,
            'is_required' => $request->boolean('is_required'),
        ];
    }
}
