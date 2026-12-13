<?php

namespace App\Http\Controllers;

use App\Enums\CameraStatus;
use App\Enums\TrainingStatus;
use App\Exports\TrainingParticipantTemplate;
use App\Http\Requests\StoreTrainingRequest;
use App\Http\Requests\UpdateTrainingRequest;
use App\Jobs\AiTask;
use App\Jobs\GenerateExportFile;
use App\Jobs\ProcessTrainingParticipantImport;
use App\Jobs\ScanZoomOffCam;
use App\Jobs\SendTrainingInvitation;
use App\Models\Divisi;
use App\Models\Document;
use App\Models\MeetingAccount;
use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Models\TrainingMeetingEvent;
use App\Models\TrainingMeetingMonitor;
use App\Models\TrainingParticipant;
use App\Models\TrainingQuizResult;
use App\Models\TrainingWaLog;
use App\Models\User;
use App\Services\WhatsAppService;
use App\Support\Ai\AiSettings;
use App\Support\QuizRules;
use App\Support\TrainingEvaluationForm;
use App\Support\TrainingParticipantTable;
use App\Support\TrainingTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Authorize('viewAny', Training::class, only: ['index'])]
#[Authorize('create', Training::class, only: ['create', 'store', 'blankParticipantTemplate'])]
#[Authorize('view', 'training', only: ['show', 'answerSheet', 'liveStats', 'export'])]
#[Authorize('delete', 'training', only: ['destroy'])]
#[Authorize('update', 'training', except: ['index', 'create', 'store', 'blankParticipantTemplate', 'show', 'answerSheet', 'liveStats', 'export', 'destroy'])]
class TrainingController extends Controller
{
    /** Written answers shown per text question on the detail page; the export has all of them. */
    private const EVALUATION_COMMENTS_SHOWN = 20;

    /**
     * Display a listing of trainings
     */
    public function index(Request $request): View
    {
        // The list only shows how many participants each training has, so count them instead of loading them.
        $table = new TrainingTable(
            $request,
            Training::with('trainer.divisi')->withCount('participants'),
            User::withTrashed()->whereIn('id', Training::query()->select('trainer_id'))->orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
        );
        $counts = $table->statusCounts();

        return view('training.index', [
            'title' => 'Pelatihan & Training',
            'active' => 'training',
            'table' => $table,
            'trainings' => $table->rows(),
            'stats' => [
                'total' => $counts->sum(),
                ...collect(TrainingStatus::cases())->mapWithKeys(fn (TrainingStatus $status) => [$status->value => $counts[$status->value] ?? 0])->all(),
            ],
        ]);
    }

    /**
     * Show form for creating a new training
     */
    public function create(): View
    {
        $divisis = Divisi::withCount('users')->orderBy('name')->get();
        $documents = Document::with('dokumentype')->orderBy('name')->get();

        return view('training.create', [
            'title' => 'Tambah Pelatihan',
            'active' => 'training',
            'users' => $this->pickerUsers(),
            'divisis' => $divisis,
            'divisiNames' => $divisis->pluck('name', 'id'),
            'documents' => $documents,
            'meetingAccounts' => $this->meetingAccounts(),
        ]);
    }

    /**
     * Store a newly created training
     */
    public function store(StoreTrainingRequest $request): RedirectResponse
    {
        $participantIds = $request->participantIds();

        $training = DB::transaction(function () use ($request, $participantIds) {
            $training = Training::create([
                ...$request->trainingData(),
                'status' => TrainingStatus::Scheduled,
                'is_quiz_active' => false,
                'is_attendance_active' => $request->boolean('is_attendance_active'),
                'quiz_mode' => $request->validated('quiz_mode') ?? 'formal',
                'has_evaluation' => $request->boolean('has_evaluation'),
                ...$request->quizRules(),
                // The create form asks about attendance in its "Langkah peserta" step, so the separate setup
                // questions are only needed when a caller did not send that answer.
                ...($request->has('has_attendance') ? [
                    'has_attendance' => $request->boolean('has_attendance'),
                    'require_attendance_proof' => $request->boolean('has_attendance') && $request->boolean('require_attendance_proof'),
                    'setup_completed_at' => now(),
                ] : [
                    'require_attendance_proof' => $request->boolean('require_attendance_proof'),
                ]),
            ]);

            $training->documents()->sync($request->validated('documents') ?? []);

            foreach ($participantIds as $userId) {
                $this->addParticipant($training, $userId);
            }

            return $training;
        });

        // Undangan peserta pilihan dikirim dulu; job import hanya mengundang peserta yang ia tambahkan, jadi tidak dobel.
        if ($request->boolean('send_wa_now')) {
            SendTrainingInvitation::dispatchForTraining($training);
        }

        $participantFile = $request->file('participant_file');
        if ($participantFile) {
            $this->queueParticipantImport($request, $training, $participantFile, $request->boolean('send_wa_now'));
        }

        $created = count($participantIds).' peserta'
            .($participantFile ? ' dipilih; peserta dari file Excel sedang diimpor di belakang layar dan hasilnya dikirim ke Notifikasi' : '');

        if (! $training->hasQuiz()) {
            return $training->needsSetup()
                ? to_route('training.setup', $training)->with([
                    'success' => "Pelatihan tanpa kuis dibuat dengan {$created}. Langkah berikutnya: atur presensi.",
                ])
                : to_route('training.show', $training)->with([
                    'success' => "Pelatihan dibuat dengan {$created}. Buka presensi dan langkah lain dari Kontrol sesi saat sesi dimulai.",
                ]);
        }

        return to_route('training.questions.index', $training)->with([
            'success' => "Pelatihan dibuat dengan {$created}. Langkah berikutnya adalah menyiapkan soal kuis.",
        ]);
    }

    /**
     * Pertanyaan pengaturan satu per satu (Ya/Tidak), setelah soal kuis dibuat.
     */
    public function setup(Training $training): View
    {
        return view('training.setup', [
            'title' => 'Pengaturan: '.$training->title,
            'active' => 'training',
            'training' => $training,
        ]);
    }

    public function saveSetup(Request $request, Training $training): RedirectResponse
    {
        $validated = $request->validate([
            'has_attendance' => ['sometimes', 'required', 'boolean'],
            'is_attendance_active' => ['required', 'boolean'],
            'require_attendance_proof' => ['required', 'boolean'],
        ]);
        $settings = array_map(fn ($value) => (bool) $value, $validated);
        $training->fill(['has_attendance' => $settings['has_attendance'] ?? $training->has_attendance]);

        // "Buka presensi sekarang?" membuka tanpa batas waktu atau menutup; jadwal yang sudah diatur di Kontrol Sesi
        // tidak ikut terhapus bila jawabannya sama dengan keadaan sekarang. Tanpa presensi, dua jawaban lainnya tidak
        // berlaku.
        $training->fill([
            ...$training->attendanceSwitchAttributes($settings['is_attendance_active']),
            'require_attendance_proof' => $training->has_attendance && $settings['require_attendance_proof'],
            'setup_completed_at' => now(),
        ])->save();

        return to_route('training.show', $training)->with('success', 'Pengaturan disimpan. Pelatihan siap dijalankan.');
    }

    /**
     * Show training detail, participants attendance, and quiz scores
     */
    public function show(Request $request, Training $training): View
    {
        $canImportDocumentQuestions = $training->hasQuiz() && $request->user()->checkPermissionTo('manage-documents');
        $relations = ['trainer', 'questions', 'evaluationQuestions', 'attendanceFields', 'documents.versions', 'documents.dokumentype'];
        if ($canImportDocumentQuestions) {
            $relations['documents.quizModule'] = fn ($query) => $query->withCount('questions');
        }
        $training->load($relations)->loadCount('participants');

        $allDocuments = Document::with('dokumentype')->orderBy('name')->get();
        $hasMeetingMonitors = TrainingMeetingMonitor::where('training_id', $training->id)->exists();
        $showMeetingActivity = ($training->hasMeetingMonitoring() && $training->meetingCode() !== null)
            || $hasMeetingMonitors
            || TrainingMeetingChatMessage::where('training_id', $training->id)->exists();
        $hasMeetingCameraData = $hasMeetingMonitors && TrainingMeetingEvent::query()
            ->whereIn('monitor_id', TrainingMeetingMonitor::where('training_id', $training->id)->select('id'))
            ->whereNotNull('camera_on')
            ->exists();
        // The camera column only shows once some participant has a camera status (recap or monitoring).
        $hasCameraStatus = $training->isOnline() && $training->participants()->whereNotNull('camera_status')->exists();
        $evaluation = $this->evaluationSummary($training);

        // Only one page of participants is loaded and rendered, so the page stays small for any class size.
        $table = new TrainingParticipantTable(
            $request,
            $training,
            showsCamera: $training->isOnline() && ($hasCameraStatus || $training->hasLiveMeetingMonitoring()),
            showsEvaluation: $training->has_evaluation && $evaluation !== null,
        );

        return view('training.show', [
            'title' => 'Detail Pelatihan: '.$training->title,
            'active' => 'training',
            'training' => $training,
            'table' => $table,
            'participants' => $table->rows(),
            'waCounts' => $table->waCounts(),
            'waTotals' => TrainingParticipantTable::waTotals($training),
            'hasCameraStatus' => $hasCameraStatus,
            'zoomParticipants' => $this->zoomParticipants($training),
            'showMeetingActivity' => $showMeetingActivity,
            'hasMeetingRecords' => $hasMeetingMonitors,
            'hasMeetingCameraData' => $hasMeetingCameraData,
            'canMonitorCamera' => $training->hasLiveMeetingMonitoring(),
            'canScanCameraWithAi' => AiSettings::isConfigured(),
            'hasAdministratorAccess' => $request->user()->isAdministrator(),
            'cameraStatusLabels' => collect(CameraStatus::cases())->mapWithKeys(fn (CameraStatus $status) => [$status->value => $status->label()])->all(),
            'allDocuments' => $allDocuments,
            'canImportDocumentQuestions' => $canImportDocumentQuestions,
            'stats' => $this->stats($training),
            'evaluation' => $evaluation,
        ]);
    }

    /**
     * Evaluation results per question for the detail page; null while the form is off and nobody has filled it in.
     *
     * @return array{count: int, average: float|null, questions: list<array<string, mixed>>, questionCount: int}|null
     */
    private function evaluationSummary(Training $training): ?array
    {
        $evaluations = $training->evaluations()->with('user:id,nama_lengkap')->latest('submitted_at')->get();

        if (! $training->has_evaluation && $evaluations->isEmpty()) {
            return null;
        }

        return [
            ...TrainingEvaluationForm::summarize($training->evaluationQuestions, $evaluations, self::EVALUATION_COMMENTS_SHOWN),
            'questionCount' => $training->evaluationQuestions->count(),
        ];
    }

    /**
     * One participant's answer sheet (and essay grading form), loaded into the detail page's modal on demand.
     */
    public function answerSheet(Training $training, TrainingQuizResult $result): View
    {
        abort_unless($result->answers, 404);

        $training->load('questions');
        $result->load('user');

        return view('training.partials.answer-sheet', [
            'training' => $training,
            'quiz' => $result,
            'userName' => $result->user->nama_lengkap ?? 'Peserta',
            'hasEssay' => $training->questionsFor($result->phase)->contains('type', 'essay'),
        ]);
    }

    /**
     * Every user as a plain row for the trainer dropdown and the participant picker of the training form. Only the
     * columns the form shows are read, without building models, so the form stays light with thousands of employees.
     *
     * @return Collection<int, object{id: int, nama_lengkap: string, employee_id: ?string, username: ?string, divisi_id: ?int, no_hp: ?string}>
     */
    private function pickerUsers(): Collection
    {
        return User::query()->toBase()
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'employee_id', 'username', 'divisi_id', 'no_hp']);
    }

    /**
     * Every participant as a small list for the camera recap review step (the dropdown that matches a meeting name to
     * a participant), without the quiz results the table rows need.
     *
     * @return Collection<int, array{id: int, name: string, id_karyawan: string, divisi: string, camera_status: ?string, camera_on_percent: ?int, attendance_status: ?string}>
     */
    private function zoomParticipants(Training $training): Collection
    {
        return $training->participants()
            ->with(['user:id,nama_lengkap,employee_id,divisi_id', 'user.divisi:id,name'])
            ->orderBy('id')
            ->get(['id', 'training_id', 'user_id', 'camera_status', 'camera_on_percent', 'attendance_status'])
            ->map(fn (TrainingParticipant $participant) => [
                'id' => $participant->id,
                'name' => $participant->user->nama_lengkap ?? 'Peserta',
                'id_karyawan' => $participant->user->employee_id ?? '-',
                'divisi' => $participant->user?->divisi->name ?? '-',
                'camera_status' => $participant->camera_status?->value,
                'camera_on_percent' => $participant->camera_on_percent,
                'attendance_status' => $participant->attendance_status,
            ])
            ->toBase();
    }

    /**
     * Attendance & quiz counters for the detail page cards, polled every few seconds by the admin page.
     */
    public function liveStats(Request $request, Training $training): JsonResponse
    {
        return response()->json([
            ...$this->stats($training, $request->boolean('preview')),
            'waRows' => $this->waRows($training, (string) $request->query('wa')),
        ]);
    }

    /**
     * Status undangan WhatsApp peserta yang diminta halaman detail (id dipisah koma), supaya baris yang masih dalam
     * antrean berganti menjadi terkirim atau gagal tanpa memuat ulang halaman.
     *
     * @return array<int, array{state: string, label: string, badge: string, detail: ?string, sentAt: ?string, attempts: int}>
     */
    private function waRows(Training $training, string $ids): array
    {
        $ids = array_slice(array_filter(array_map(intval(...), explode(',', $ids))), 0, TrainingParticipantTable::PER_PAGE_OPTIONS[3]);
        if ($ids === []) {
            return [];
        }

        return $training->participants()->whereKey($ids)->withWaSummary()->get()
            ->mapWithKeys(function (TrainingParticipant $participant) {
                $state = TrainingParticipantTable::waStateOf($participant);
                $summary = $participant->waSummary();

                return [$participant->id => [
                    'state' => $state,
                    ...TrainingParticipantTable::WA_STATES[$state],
                    'detail' => $participant->waState()['detail'],
                    'sentAt' => $participant->wa_sent_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                    'attempts' => $summary['autoSuccess'] + $summary['autoFailed'],
                ]];
            })->all();
    }

    /**
     * Show form for editing training
     */
    public function edit(Training $training): View
    {
        $training->load('documents');
        $divisis = Divisi::withCount('users')->orderBy('name')->get();
        $documents = Document::with('dokumentype')->orderBy('name')->get();
        $selectedParticipants = $training->participants()->pluck('user_id')->all();
        $selectedDocuments = $training->documents->pluck('id')->toArray();

        return view('training.edit', [
            'title' => 'Edit Jadwal Pelatihan',
            'active' => 'training',
            'training' => $training,
            'users' => $this->pickerUsers(),
            'divisis' => $divisis,
            'divisiNames' => $divisis->pluck('name', 'id'),
            'documents' => $documents,
            'selectedParticipants' => $selectedParticipants,
            'selectedDocuments' => $selectedDocuments,
            'meetingAccounts' => $this->meetingAccounts($training),
        ]);
    }

    private function meetingAccounts(?Training $training = null): Collection
    {
        return MeetingAccount::query()
            ->where('user_id', auth()->id())
            ->when($training?->meeting_account_id, fn ($query, $accountId) => $query->orWhere('id', $accountId))
            ->orderBy('name')
            ->get(['id', 'name', 'user_id', 'provider']);
    }

    /**
     * Update training details and participants
     */
    public function update(UpdateTrainingRequest $request, Training $training): RedirectResponse
    {
        DB::transaction(function () use ($request, $training) {
            $training = Training::lockForUpdate()->findOrFail($training->id);
            $data = [
                ...$request->trainingData($training),
                'quiz_mode' => $request->validated('quiz_mode') ?? $training->quiz_mode ?? 'formal',
                ...$request->quizRules(),
            ];

            if ($request->has('is_attendance_active')) {
                $data = [...$data, ...$training->attendanceSwitchAttributes($request->boolean('is_attendance_active'))];
            }
            if ($request->has('require_attendance_proof')) {
                $data['require_attendance_proof'] = $request->boolean('require_attendance_proof');
            }
            if ($request->has('has_evaluation')) {
                $data['has_evaluation'] = $request->boolean('has_evaluation');
            }

            $training->update($data);
            $training->documents()->sync($request->validated('documents') ?? []);

            $newParticipantIds = $request->participantIds();
            $existingParticipantIds = $training->participants()->pluck('user_id')->all();

            foreach (array_diff($newParticipantIds, $existingParticipantIds) as $userId) {
                $this->addParticipant($training, $userId);
            }

            $removedParticipantIds = array_diff($existingParticipantIds, $newParticipantIds);
            // Hanya peserta yang sudah ada saat form dibuka yang bisa dikeluarkan: peserta hasil impor yang masuk
            // selama form terbuka tidak ada di form, tetapi bukan berarti dikeluarkan pemateri.
            if ($request->has('participants_saved')) {
                $removedParticipantIds = array_intersect($removedParticipantIds, array_map('intval', $request->validated('participants_saved') ?? []));
            }
            if ($removedParticipantIds !== []) {
                $training->participants()->whereIn('user_id', $removedParticipantIds)->get()->each->remove();
            }
        });

        return to_route('training.show', $training)->with([
            'success' => 'Pelatihan berhasil diperbarui!',
        ]);
    }

    /**
     * Attach documents to training from detail page
     */
    public function attachDocument(Request $request, Training $training): RedirectResponse
    {
        $request->validate([
            'document_ids' => 'required|array|min:1',
            'document_ids.*' => 'exists:documents,id',
        ]);

        $training->documents()->syncWithoutDetaching($request->document_ids);

        return back()->with('success', 'Dokumen materi berhasil dilampirkan ke pelatihan!');
    }

    /**
     * Detach document from training
     */
    public function detachDocument(Training $training, Document $document): RedirectResponse
    {
        $training->documents()->detach($document);

        return back()->with('success', 'Dokumen materi berhasil dilepas dari pelatihan.');
    }

    /**
     * Update training status
     */
    public function updateStatus(Request $request, Training $training): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::enum(TrainingStatus::class)]]);
        $status = $request->enum('status', TrainingStatus::class);

        $training->update(['status' => $status]);

        return back()->with('success', "Status pelatihan berhasil diubah menjadi: {$status->label()}");
    }

    /**
     * Open/close the posttest (the main quiz).
     */
    public function toggleQuiz(Request $request, Training $training): RedirectResponse
    {
        return $this->togglePhase($request, $training, Training::PHASE_POSTTEST);
    }

    /**
     * Open/close the pretest.
     */
    public function togglePretest(Request $request, Training $training): RedirectResponse
    {
        return $this->togglePhase($request, $training, Training::PHASE_PRETEST);
    }

    /**
     * Open or close a quiz phase. The buttons send what they mean (open=1/0), so "Kunci" pressed right after the time
     * ran out locks the phase instead of reopening it; without it the current state is flipped.
     */
    private function togglePhase(Request $request, Training $training, string $phase): RedirectResponse
    {
        $isPretest = $phase === Training::PHASE_PRETEST;
        // Sama dengan sebutan di Kontrol Sesi: kuis utama disebut Posttest bila pelatihannya juga punya pretest.
        $label = $isPretest ? 'Pretest' : ($training->has_pretest ? 'Posttest' : 'Kuis pelatihan');
        $open = $request->has('open') ? $request->boolean('open') : ! $training->isPhaseActive($phase);

        if (! $open) {
            $training->closePhase($phase);

            return back()->with('success', $isPretest ? 'Pretest telah DITUTUP.' : "{$label} telah DITUTUP sementara.");
        }

        if (! $training->hasPhase($phase)) {
            return back()->with('error', Training::phaseLabel($phase).' dimatikan di Aturan Kuis pelatihan ini.');
        }

        if (! $training->phaseQuestions($phase)->exists()) {
            return back()->with('error', $isPretest
                ? 'Pretest belum bisa dibuka: buat minimal 1 soal yang dipakai di pretest terlebih dahulu.'
                : 'Kuis belum bisa dibuka: buat soal kuis terlebih dahulu.');
        }

        // Soal pilihan ganda tanpa kunci yang valid membuat semua jawaban peserta pada soal itu dihitung salah.
        $invalidKeys = $training->load('questions')->questionsFor($phase)->reject->hasValidKey()->count();
        if ($invalidKeys > 0) {
            return back()->with('error', "{$invalidKeys} soal pilihan ganda belum punya kunci jawaban yang valid. Perbaiki dulu di halaman Soal Kuis (soal bertanda \"Kunci jawaban tidak valid\").");
        }

        return $this->openFromDialog($request, $training, $phase, $label);
    }

    /**
     * Open a timed step (pretest, posttest, attendance) the way the "Buka" dialog asks: now or by itself at a clock
     * time, closing at a clock time, after some minutes, or never.
     */
    private function openFromDialog(Request $request, Training $training, string $phase, string $label): RedirectResponse
    {
        if ($training->isClosed()) {
            return back()->with('error', 'Ubah status pelatihan menjadi Berlangsung sebelum membuka langkah ini.');
        }
        $opensAt = $this->openingTime($request, $training);
        $closesAt = $this->closingTime($request, $training, $phase, $opensAt);
        $training->openPhase($phase, $closesAt, $opensAt);

        if ($opensAt) {
            return back()->with('success', "{$label} DIJADWALKAN buka ".Training::timeLabel($opensAt).($closesAt
                ? " dan tutup otomatis pukul {$closesAt->format('H:i')}."
                : ', tanpa batas waktu.'));
        }

        $audience = $training->has_attendance && ! $training->attendanceFromMeeting()
            && in_array($phase, [Training::STEP_EVALUATION, Training::STEP_POSTTEST], true)
            ? 'peserta yang sudah tercatat Hadir'
            : 'seluruh peserta';

        return back()->with('success', "{$label} telah DIBUKA untuk {$audience}".($closesAt
            ? ", tutup otomatis pukul {$closesAt->format('H:i')}."
            : '!'));
    }

    /**
     * Change when an open timed step (pretest, posttest, attendance) closes: a fixed clock time, minutes from now,
     * or no time limit.
     */
    public function updateQuizDeadline(Request $request, Training $training): RedirectResponse
    {
        $phase = $request->validate(['phase' => ['required', Rule::in(Training::TIMED_STEPS)]])['phase'];
        $label = Training::phaseLabel($phase);

        if (! $training->isPhaseActive($phase)) {
            return back()->with('error', "Waktu hanya bisa diatur selama {$label} terbuka. Buka {$label} terlebih dahulu.");
        }

        $training->setPhaseClosesAt($phase, $this->closingTime($request, $training, $phase));
        $closesAt = $training->phaseClosesAt($phase);

        return back()->with('success', $closesAt
            ? "{$label} tutup otomatis pukul {$closesAt->format('H:i')}."
            : "{$label} sekarang tanpa batas waktu; kunci secara manual bila sudah selesai.");
    }

    /**
     * When a phase should open, as chosen in the "Buka" dialog: now (null), or by itself at a clock time
     * (open_mode=clock) on the training day. A time that has already passed opens the phase right away.
     */
    private function openingTime(Request $request, Training $training): ?Carbon
    {
        $choice = $request->validate([
            'open_mode' => ['nullable', Rule::in(['now', 'clock'])],
            'open_time' => ['nullable', 'required_if:open_mode,clock', 'date_format:H:i'],
        ], [
            'open_time.required_if' => 'Isi jam bukanya, mis. 09:40.',
            'open_time.date_format' => 'Jam buka harus berformat jam:menit, mis. 09:40.',
        ]);

        if (($choice['open_mode'] ?? null) !== 'clock') {
            return null;
        }

        $opensAt = $training->scheduleDate()->setTimeFromTimeString($choice['open_time']);

        return $opensAt->isFuture() ? $opensAt : null;
    }

    /**
     * When a phase should close, as chosen in the "Buka / Atur waktu" dialog: at a clock time (close_mode=clock),
     * some minutes after it opens (minutes), or never (none). Without a choice the time limit from Aturan Kuis
     * applies ($phase null, the evaluation form, has no such default). $opensAt is the scheduled opening; null
     * means it is open from now.
     */
    private function closingTime(Request $request, Training $training, ?string $phase, ?Carbon $opensAt = null): ?Carbon
    {
        $choice = $request->validate([
            'close_mode' => ['nullable', Rule::in(['clock', 'minutes', 'none'])],
            'close_time' => ['nullable', 'required_if:close_mode,clock', 'date_format:H:i'],
            'close_minutes' => ['nullable', 'required_if:close_mode,minutes', 'integer', 'min:1', 'max:'.QuizRules::MAX_DURATION_MINUTES],
        ], [
            'close_time.required_if' => 'Isi jam tutupnya, mis. 09:50.',
            'close_time.date_format' => 'Jam tutup harus berformat jam:menit, mis. 09:50.',
            'close_minutes.required_if' => 'Isi berapa menit terbukanya.',
        ]);
        $from = $opensAt ?? now();

        return match ($choice['close_mode'] ?? null) {
            'none' => null,
            'minutes' => $from->copy()->addMinutes((int) $choice['close_minutes']),
            'clock' => $this->closingClock($choice['close_time'], $from, scheduled: $opensAt !== null),
            default => $phase ? $training->defaultClosesAt($phase, $from) : null,
        };
    }

    /**
     * The closing clock time on the day the phase opens. It must come after the opening, otherwise the phase would
     * close the moment it opens.
     */
    private function closingClock(string $time, Carbon $from, bool $scheduled): Carbon
    {
        $closesAt = $from->copy()->setTimeFromTimeString($time);

        if ($closesAt->lessThanOrEqualTo($from)) {
            throw ValidationException::withMessages(['close_time' => $scheduled
                ? "Jam tutup {$time} harus setelah jam buka {$from->format('H:i')}."
                : "Jam tutup {$time} sudah lewat (sekarang pukul {$from->format('H:i')}). Isi jam yang lebih dari sekarang.",
            ]);
        }

        return $closesAt;
    }

    /**
     * Give participants more time on a timed step (pretest, posttest, attendance) that is open with a time limit.
     */
    public function extendQuizTime(Request $request, Training $training): RedirectResponse
    {
        $validated = $request->validate([
            'phase' => ['required', Rule::in(Training::TIMED_STEPS)],
            'minutes' => ['required', 'integer', 'min:1', 'max:120'],
        ]);
        $phase = $validated['phase'];

        if (! $training->extendPhase($phase, (int) $validated['minutes'])) {
            return back()->with('error', 'Waktu hanya bisa ditambah selama '.Training::phaseLabel($phase).' terbuka dengan batas waktu.');
        }

        return back()->with('success', Training::phaseLabel($phase)." ditambah {$validated['minutes']} menit, tutup otomatis pukul {$training->phaseClosesAt($phase)->format('H:i')}.");
    }

    /**
     * Turn the evaluation form on/off. Answers already sent are kept either way. Turning it off also closes it
     * (see Training::booted()); turning it on leaves it closed until the trainer opens it.
     */
    public function toggleEvaluation(Training $training): RedirectResponse
    {
        $training->update(['has_evaluation' => ! $training->has_evaluation]);

        if (! $training->has_evaluation) {
            return back()->with('success', 'Form evaluasi DINONAKTIFKAN. Jawaban yang sudah masuk tetap tersimpan.');
        }

        return back()->with('success', 'Form evaluasi DIAKTIFKAN. Form masih tertutup: buka lewat Buka Evaluasi saat peserta boleh mengisinya'
            .($training->evaluationFollowsPosttest() ? ' (sebelum posttest, supaya waktu posttest tidak terpotong)' : '')
            .'. Pertanyaannya bisa diubah lewat Kelola Pertanyaan.');
    }

    /**
     * Save the shared "Aturan Kuis" block (pretest/posttest on-off, attempts, answers, mode) from Kontrol Sesi.
     */
    public function updateQuizRules(Request $request, Training $training): RedirectResponse
    {
        $validated = $request->validate(Training::quizRuleValidation());
        $training->update(Training::quizRulesFromInput($validated['quiz'] ?? []));

        return back()->with('success', 'Aturan kuis disimpan.');
    }

    /**
     * Open or close attendance. Like the pretest and posttest it can open now or by itself at a clock time, and
     * close at a clock time, after some minutes, or never. The buttons send what they mean (open=1/0), so "Kunci"
     * pressed right after the time ran out locks it instead of reopening it; without it the current state is flipped.
     */
    public function toggleAttendance(Request $request, Training $training): RedirectResponse
    {
        if (! $training->has_attendance) {
            return back()->with('error', 'Presensi tidak dipakai di pelatihan ini. Nyalakan dulu lewat Pakai Presensi.');
        }

        if ($training->attendanceFromMeeting()) {
            return back()->with('error', 'Presensi pelatihan ini diambil dari catatan meeting. Simpan presensinya di halaman meeting.');
        }

        $open = $request->has('open') ? $request->boolean('open') : ! $training->isAttendanceOpen();

        if (! $open) {
            $training->closePhase(Training::STEP_ATTENDANCE);

            return back()->with('success', 'Presensi kehadiran pelatihan telah DITUTUP sementara.');
        }

        return $this->openFromDialog($request, $training, Training::STEP_ATTENDANCE, 'Presensi kehadiran pelatihan');
    }

    /**
     * Turn attendance on/off for the whole training. Off means participants are never asked to confirm attendance
     * and the attendance figures are hidden; records already made are kept.
     */
    public function toggleAttendanceUse(Training $training): RedirectResponse
    {
        $uses = ! $training->has_attendance;
        // Mematikan presensi ikut menutupnya dan menghapus jadwalnya (lihat Training::booted()).
        $training->update(['has_attendance' => $uses]);

        return back()->with('success', match (true) {
            ! $uses => 'Presensi TIDAK DIPAKAI di pelatihan ini. Data presensi yang sudah masuk tetap tersimpan.',
            $training->attendanceFromMeeting() => 'Presensi DIPAKAI lagi. Presensinya diambil dari catatan meeting; simpan di halaman meeting.',
            default => 'Presensi DIPAKAI lagi. Buka presensi saat sesi dimulai.',
        });
    }

    /**
     * Open or close the evaluation form. Like attendance and the quizzes it stays closed until the trainer opens it:
     * now or by itself at a clock time, closing at a clock time, after some minutes, or never. It never opens on its
     * own from the training status or the posttest. The buttons send what they mean (open=1/0); without it the
     * current state is flipped.
     */
    public function toggleEvaluationAccess(Request $request, Training $training): RedirectResponse
    {
        $open = $request->has('open') ? $request->boolean('open') : ! $training->evaluationWindowOpen();

        if (! $open) {
            $training->closePhase(Training::STEP_EVALUATION);

            return back()->with('success', 'Form evaluasi telah DITUTUP.');
        }

        if (! $training->has_evaluation) {
            return back()->with('error', 'Form evaluasi tidak dipakai di pelatihan ini. Nyalakan dulu lewat Aktifkan.');
        }

        if (! $training->hasEvaluationForm()) {
            return back()->with('error', 'Form evaluasi belum bisa dibuka: tambahkan pertanyaannya dulu lewat Kelola pertanyaan.');
        }

        return $this->openFromDialog($request, $training, Training::STEP_EVALUATION, 'Form evaluasi');
    }

    /**
     * Save the order of the participant steps (join the session, pretest, attendance, evaluation form, posttest).
     * The order drives the portal cards and their "Langkah N" numbers, the trainer's own step list, and whether the
     * evaluation form has to be filled in before the posttest.
     */
    public function updatePortalSteps(Request $request, Training $training): RedirectResponse
    {
        $steps = array_keys(Training::PORTAL_STEPS);
        $validated = $request->validate([
            'steps' => ['required', 'array', 'size:'.count($steps)],
            'steps.*' => ['required', 'distinct', Rule::in($steps)],
        ], [
            'steps.size' => 'Urutan langkah harus memuat kelima langkah.',
            'steps.*.distinct' => 'Tiap langkah hanya boleh muncul sekali dalam urutan.',
        ]);

        $training->update(['portal_steps' => array_values($validated['steps'])]);

        return back()->with('success', 'Urutan langkah peserta disimpan: '
            .implode(' → ', array_map(fn (string $step) => Training::PORTAL_STEPS[$step], $training->portalSteps())).'.');
    }

    /**
     * Toggle whether screenshot proof is required for attendance
     */
    public function toggleAttendanceProof(Training $training): RedirectResponse
    {
        $newStatus = ! $training->require_attendance_proof;
        $training->update(['require_attendance_proof' => $newStatus]);

        $message = $newStatus
            ? 'Screenshot bukti kehadiran (Zoom/Pelatihan) kini DIWAJIBKAN untuk peserta!'
            : 'Syarat upload screenshot bukti kehadiran kini DINONAKTIFKAN (opsional).';

        return back()->with('success', $message);
    }

    /**
     * Broadcast WhatsApp notification to all participants
     */
    public function broadcastWa(Training $training): RedirectResponse
    {
        $queued = SendTrainingInvitation::dispatchForTraining($training);

        return back()->with([
            'success' => "{$queued} pesan WhatsApp dimasukkan ke antrean dan dikirim di latar belakang. Status tiap peserta akan diperbarui otomatis.",
        ]);
    }

    /**
     * Import peserta dari Excel di belakang layar. Data user yang cocok di master User ikut dimutakhirkan sesuai hak
     * akses pengimpor; hasilnya dikirim lewat notifikasi.
     */
    public function importParticipants(Request $request, Training $training): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'send_wa' => ['nullable', 'boolean'],
        ]);

        $this->queueParticipantImport($request, $training, $request->file('file'), $request->boolean('send_wa'));

        return to_route('training.show', $training)->withFragment('peserta')->with('info', ProcessTrainingParticipantImport::QUEUED_MESSAGE);
    }

    public function participantTemplate(Training $training): BinaryFileResponse
    {
        return Excel::download(new TrainingParticipantTemplate, 'template_peserta_'.Str::slug($training->title).'.xlsx');
    }

    /**
     * Template import peserta untuk form Tambah Pelatihan, sebelum pelatihannya ada.
     */
    public function blankParticipantTemplate(): BinaryFileResponse
    {
        return Excel::download(new TrainingParticipantTemplate, 'template_peserta.xlsx');
    }

    /**
     * Simpan file peserta ke disk "local" lalu proses di belakang layar (dipakai Kelola peserta dan Tambah Pelatihan).
     */
    private function queueParticipantImport(Request $request, Training $training, UploadedFile $file, bool $sendInvitations): void
    {
        $path = $file->storeAs('imports', Str::uuid().'.'.$file->getClientOriginalExtension(), 'local');

        ProcessTrainingParticipantImport::dispatch($request->user()->id, $training->id, $path, $sendInvitations);
    }

    /**
     * Keluarkan peserta (mis. takeout) dari pelatihan, beserta hasil kuis, evaluasi, dan presensinya.
     */
    public function removeParticipant(Training $training, TrainingParticipant $participant): RedirectResponse
    {
        $name = $participant->user->nama_lengkap ?? 'Peserta';
        $participant->remove();

        return to_route('training.show', $training)->withFragment('peserta')
            ->with('success', "{$name} dikeluarkan dari pelatihan. Link portal, hasil kuis, presensi, dan evaluasinya ikut dihapus.");
    }

    /**
     * Kirim manual: catat di riwayat siapa yang membukanya, lalu buka WhatsApp ke nomor peserta dengan teks undangan
     * yang sama seperti kiriman otomatis. Dipakai saat gateway WAGHub bermasalah.
     */
    public function sendManualWa(Request $request, Training $training, TrainingParticipant $participant): RedirectResponse
    {
        $links = WhatsAppService::manualInvitationLinks($training, $participant);

        if (! $links) {
            return to_route('training.show', $training)->withFragment('peserta')
                ->with('error', 'No. HP '.($participant->user->nama_lengkap ?? 'peserta').' kosong atau tidak valid. Perbaiki di Pengaturan > User lalu coba lagi.');
        }

        $participant->logWa(TrainingWaLog::CHANNEL_MANUAL, true, null, $participant->user->no_hp, $request->user()->id);

        // WhatsApp Web tidak bisa dibuka di HP; di sana wa.me membuka aplikasi WhatsApp.
        $onPhone = preg_match('/Android|iPhone|iPad|Mobile/i', (string) $request->userAgent()) === 1;

        return redirect()->away($links[$onPhone ? 'app' : 'web']);
    }

    /**
     * Send WA notification to a single participant
     */
    public function sendSingleWa(Request $request, Training $training, TrainingParticipant $participant): RedirectResponse
    {
        $result = WhatsAppService::sendToParticipant($participant, $request->user()->id);

        if ($result['status']) {
            return back()->with('success', "Pesan WhatsApp berhasil dikirim ke {$participant->user->nama_lengkap}.");
        } else {
            return back()->with('error', "Gagal kirim WA ke {$participant->user->nama_lengkap}: {$result['message']}. Gunakan tombol Kirim manual di kolom WhatsApp untuk mengirim lewat WhatsApp Web.");
        }
    }

    /**
     * Reset participant quiz results so they can retake
     */
    public function resetParticipantQuiz(Training $training, TrainingParticipant $participant): RedirectResponse
    {
        // Pretest dan posttest sekaligus.
        TrainingQuizResult::where('training_participant_id', $participant->id)->delete();
        TrainingQuizResult::where('training_id', $training->id)->where('user_id', $participant->user_id)->delete();

        return back()->with('success', "Status kuis untuk {$participant->user->nama_lengkap} berhasil di-reset. Peserta dapat mengerjakan kuis kembali.");
    }

    /**
     * Delete a participant's evaluation answers so they can fill in the form again. The form itself stays as the
     * trainer set it: the participant can only refill it while it is open.
     */
    public function resetParticipantEvaluation(Training $training, TrainingParticipant $participant): RedirectResponse
    {
        $name = $participant->user->nama_lengkap;

        if ($participant->evaluation()->delete() === 0) {
            return back()->with('error', "{$name} belum mengisi form evaluasi, jadi tidak ada yang di-reset.");
        }

        return back()->with('success', "Evaluasi {$name} berhasil di-reset. Peserta dapat mengisi form evaluasi kembali"
            .($training->isEvaluationOpen() ? '.' : ' setelah form dibuka lewat Buka Evaluasi.'));
    }

    /**
     * Reset participant attendance status back to 'pending' (Belum Absen)
     */
    public function resetParticipantAttendance(Training $training, TrainingParticipant $participant): RedirectResponse
    {

        // Foto bukti, isian form presensi, dan pasangan dari catatan meeting ikut dihapus.
        $participant->update([
            'attendance_status' => 'pending',
            'attended_at' => null,
            'attendance_notes' => null,
            ...TrainingParticipant::NO_MEETING_ATTENDANCE,
            ...$participant->clearAttendanceFiles(),
        ]);

        return back()->with('success', "Status presensi untuk {$participant->user->nama_lengkap} berhasil diubah menjadi ".mb_strtoupper($training->attendancePendingLabel()).'.');
    }

    /**
     * Update participant attendance status & notes manually by admin
     */
    public function updateParticipantAttendance(Request $request, Training $training, TrainingParticipant $participant): RedirectResponse
    {

        $validated = $request->validate([
            'attendance_status' => 'required|in:pending,hadir,tidak_hadir',
            'attendance_notes' => 'nullable|string|max:255',
        ]);

        // Catatan yang ditulis sistem (dari catatan meeting atau rekap kamera) menjelaskan presensi yang lama. Bila
        // pelatih mengubah presensinya tanpa menulis alasan sendiri, catatan itu diganti supaya tidak bertentangan.
        $notes = $validated['attendance_notes'] ?? null;
        if ($validated['attendance_status'] !== $participant->attendance_status && filled($notes)
            && $notes === $participant->attendance_notes && $participant->attendanceNoteIsReplaceable()) {
            $notes = $validated['attendance_status'] === 'pending' ? null : TrainingParticipant::MANUAL_NOTE;
        }

        $data = [
            'attendance_status' => $validated['attendance_status'],
            'attendance_notes' => $notes,
        ];

        if ($validated['attendance_status'] === 'pending') {
            $data = [...$data, ...$participant->clearAttendanceFiles(), ...TrainingParticipant::NO_MEETING_ATTENDANCE];
            $data['attended_at'] = null;
        } elseif ($validated['attendance_status'] === 'hadir' && ! $participant->attended_at) {
            $data['attended_at'] = now();
        } elseif ($validated['attendance_status'] === 'tidak_hadir') {
            $data['attended_at'] = null;
            if (! $training->attendanceFromMeeting()) {
                $data['attendance_details'] = [...($participant->attendance_details ?? []), 'reviewed' => true];
            }
        }

        $participant->update($data);

        return back()->with('success', "Presensi {$participant->user->nama_lengkap} berhasil diperbarui.");
    }

    /**
     * Grade essay answers by trainer
     */
    public function gradeEssay(Request $request, Training $training, TrainingQuizResult $result): RedirectResponse
    {
        $validated = $request->validate([
            'essay_score' => 'required|numeric|min:0|max:100',
            'essay_feedback' => 'nullable|string|max:500',
        ]);

        $essayScore = (float) $validated['essay_score'];
        $mcScore = $result->mc_score !== null ? (float) $result->mc_score : 100;

        // Bobot dihitung dari soal fase yang dikerjakan (pretest dan posttest bisa memakai soal berbeda).
        $questions = $training->load('questions')->questionsFor($result->phase);
        $essayQuestionsCount = $questions->where('type', 'essay')->count();
        $mcQuestionsCount = $questions->count() - $essayQuestionsCount;
        $totalQuestions = $questions->count();

        if ($totalQuestions > 0 && $mcQuestionsCount > 0 && $essayQuestionsCount > 0) {
            // Proportional weighting based on questions count
            $mcWeight = $mcQuestionsCount / $totalQuestions;
            $essayWeight = $essayQuestionsCount / $totalQuestions;
            $finalScore = round(($mcScore * $mcWeight) + ($essayScore * $essayWeight), 2);
        } elseif ($essayQuestionsCount > 0 && $mcQuestionsCount === 0) {
            $finalScore = $essayScore;
        } else {
            $finalScore = $mcScore;
        }

        $result->update([
            'essay_score' => $essayScore,
            'essay_feedback' => $validated['essay_feedback'] ?? null,
            'essay_status' => 'graded',
            'reviewed_at' => now(),
            'score' => $finalScore,
        ]);

        return back()->with('success', "Nilai essay berhasil disimpan! Nilai akhir peserta kini {$finalScore}/100.");
    }

    /**
     * Re-score every quiz result of the training (pretest and posttest) against the current answer keys, for use
     * after a wrong key was corrected. Essay scores already given are kept.
     */
    public function regradeQuiz(Training $training): RedirectResponse
    {
        $questions = $training->questions()->get();
        $total = 0;
        $changed = 0;

        DB::transaction(function () use ($training, $questions, &$total, &$changed) {
            $training->results()->orderBy('id')->each(function (TrainingQuizResult $result) use ($questions, &$total, &$changed) {
                $total++;
                $changed += $result->regrade($questions) ? 1 : 0;
            });
        });

        return back()->with('success', match (true) {
            $total === 0 => 'Belum ada peserta yang mengerjakan kuis, jadi tidak ada nilai untuk dihitung ulang.',
            $changed === 0 => "Nilai {$total} hasil kuis sudah sesuai kunci jawaban saat ini; tidak ada yang berubah.",
            default => "Nilai dihitung ulang memakai kunci jawaban saat ini: {$changed} dari {$total} hasil kuis berubah.",
        });
    }

    /**
     * Delete a training
     */
    public function destroy(Training $training): RedirectResponse
    {
        $training->delete();

        return to_route('training.index')->with('success', 'Pelatihan berhasil dihapus!');
    }

    /**
     * Export attendance and quiz results to Excel (.xlsx) in the background; the file arrives as a notification.
     */
    public function export(Request $request, Training $training): RedirectResponse
    {
        GenerateExportFile::dispatch($request->user()->id, GenerateExportFile::TRAINING, $training->id);

        return back()->with('info', GenerateExportFile::QUEUED_MESSAGE);
    }

    /**
     * Start a Gemini scan of meeting screenshots for each participant's camera status. The scan can take minutes, so it runs on the
     * AI queue; the page polls zoomScanStatus for the result.
     */
    public function scanZoomAi(Request $request, Training $training): JsonResponse
    {
        abort_unless($training->isOnline(), 404);

        $request->validate([
            'images' => 'required|array|min:1|max:10',
            'images.*' => 'required|string', // base64 strings compressed client-side
        ]);

        if (! AiSettings::isConfigured()) {
            return response()->json(['success' => false, 'message' => AiSettings::notConfiguredMessage()], 422);
        }

        $token = AiTask::newToken();

        if (ScanZoomOffCam::storeImages($token, $request->input('images')) === 0) {
            return response()->json(['success' => false, 'message' => 'Format gambar screenshot tidak valid atau file tidak dapat dibaca.'], 422);
        }

        ScanZoomOffCam::dispatch($token, $training->id);

        return response()->json(['success' => true, 'token' => $token]);
    }

    /**
     * Result of scanZoomAi, polled by the training detail page.
     */
    public function zoomScanStatus(Training $training, string $token): JsonResponse
    {
        abort_unless($training->isOnline(), 404);

        $result = AiTask::status($token);

        if (! $result) {
            return response()->json(['status' => 'failed', 'message' => 'Proses scan tidak ditemukan atau sudah kedaluwarsa. Silakan ulangi.'], 404);
        }

        return response()->json($result);
    }

    /**
     * Simpan rekap kamera yang sudah diverifikasi pelatih (dari monitoring, pindaian AI, atau catatan manual). Status
     * yang disimpan menggantikan rekap sebelumnya.
     *
     * Rekap kamera tidak mengubah presensi peserta.
     */
    public function saveCameraStatus(Request $request, Training $training): JsonResponse
    {
        abort_unless($training->isOnline(), 404);
        $request->validate([
            'items' => 'required|array',
            'items.*.participant_id' => 'required|integer',
            'items.*.camera_status' => ['required', Rule::enum(CameraStatus::class)],
            'items.*.camera_on_percent' => 'nullable|integer|min:0|max:100',
            'items.*.zoom_name' => 'nullable|string|max:255',
        ]);

        $participants = $training->participants()
            ->whereIn('id', array_column($request->input('items'), 'participant_id'))
            ->get()
            ->keyBy('id');
        $updatedCount = 0;

        foreach ($request->input('items') as $item) {
            $participant = $participants->get($item['participant_id']);
            if (! $participant) {
                continue;
            }

            $status = CameraStatus::from($item['camera_status']);
            $data = [
                'camera_status' => $status,
                'camera_on_percent' => $item['camera_on_percent'] ?? null,
                'camera_recorded_at' => now(),
                'meeting_display_name' => filled($item['zoom_name'] ?? null) ? $item['zoom_name'] : $participant->meeting_display_name,
            ];
            $participant->update($data);
            $updatedCount++;
        }

        return response()->json([
            'success' => true,
            'message' => "Status kamera {$updatedCount} peserta berhasil disimpan.",
            'updated_count' => $updatedCount,
            'replaced_hadir' => 0,
        ]);
    }

    /**
     * Pilih status kamera satu peserta langsung dari daftar peserta (tanpa persentase), atau kosongkan rekapnya.
     */
    public function updateCameraStatus(Request $request, Training $training, TrainingParticipant $participant): JsonResponse
    {
        abort_unless($training->isOnline(), 404);
        $validated = $request->validate([
            'camera_status' => ['nullable', Rule::enum(CameraStatus::class)],
        ]);

        $status = isset($validated['camera_status']) ? CameraStatus::from($validated['camera_status']) : null;
        $participant->update([
            'camera_status' => $status,
            'camera_on_percent' => null,
            'camera_recorded_at' => $status ? now() : null,
        ]);

        $name = $participant->user->nama_lengkap ?? 'Peserta';

        return response()->json([
            'success' => true,
            'camera_status' => $status?->value,
            'label' => $status?->label(),
            'message' => $status ? "{$name} tercatat {$status->label()}." : "Status kamera {$name} dikosongkan.",
        ]);
    }

    /**
     * Counted by the database: this is polled every few seconds, so it must not load participants and quiz answers.
     *
     * @return array{total: int, attended: int, absent: int, pending: int, review: int, quizSubmitted: int, avgScore: float|int, pretestSubmitted: int, pretestAvg: float|int}
     */
    private function stats(Training $training, bool $final = false): array
    {
        $counts = $training->participants()->toBase()
            ->selectRaw(TrainingParticipant::attendanceSql($training, $final).' AS state, COUNT(*) AS amount')
            ->groupBy('state')->pluck('amount', 'state');
        // The counted quiz is the training's main phase: the posttest, or the pretest when that is all it has.
        $quiz = $this->phaseStats($training, $training->mainPhase());
        $pretest = $this->phaseStats($training, $training->has_pretest && $training->has_posttest ? Training::PHASE_PRETEST : null);

        return [
            'total' => $counts->sum(),
            'attended' => (int) $counts->get('hadir', 0),
            'absent' => (int) $counts->get('tidak_hadir', 0),
            'pending' => (int) $counts->get('pending', 0),
            'review' => (int) $counts->get('review', 0),
            'quizSubmitted' => $quiz['submitted'],
            'avgScore' => $quiz['average'],
            'pretestSubmitted' => $pretest['submitted'],
            'pretestAvg' => $pretest['average'],
        ];
    }

    /**
     * How many participants finished a phase and their average score; zeros when the training has no such phase.
     *
     * @return array{submitted: int, average: float|int}
     */
    private function phaseStats(Training $training, ?string $phase): array
    {
        if ($phase === null) {
            return ['submitted' => 0, 'average' => 0];
        }

        $row = $training->results()->where('phase', $phase)->toBase()->selectRaw('COUNT(*) as submitted, AVG(score) as average')->first();
        $submitted = (int) $row->submitted;

        return ['submitted' => $submitted, 'average' => $submitted > 0 ? round((float) $row->average, 1) : 0];
    }

    private function addParticipant(Training $training, int $userId): TrainingParticipant
    {
        return TrainingParticipant::createFor($training, $userId);
    }
}
