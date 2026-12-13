<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMeetingAttendance;
use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Models\TrainingMeetingMonitor;
use App\Support\MeetingActivityTable;
use App\Support\MeetingHistoryTable;
use App\Support\MeetingParticipantTable;
use App\Support\Meetings\MeetingAttendanceReport;
use App\Support\Meetings\MeetingCameraReport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman aktivitas meeting sebuah pelatihan: pemantauan langsung, riwayat aktivitas, dan chat publik. Cara
 * bergabung dan format chat ditentukan MeetingProvider platform pelatihannya.
 */
class TrainingMeetingController extends Controller
{
    public function show(Request $request, Training $training): View
    {
        Gate::authorize('update', $training);

        [$currentMeeting, $meetingCode, $meetingOptions] = $this->selectMeeting($request, $training);
        $account = $meetingCode === $currentMeeting && $training->hasMeetingMonitoring()
            ? $training->meetingAccount()->first()
            : null;

        return view('training.meeting', [
            'title' => 'Aktivitas Meeting',
            'active' => 'training',
            'training' => $training,
            'provider' => $training->meetingProvider(),
            'meetingAccount' => $account,
            'currentMeeting' => $currentMeeting,
            'meetingCode' => $meetingCode,
            'meetingOptions' => $meetingOptions,
            ...$this->activityData(
                $request,
                $training,
                $meetingCode,
                $account === null ? null : $training->meetingMonitorRevision($account),
            ),
            'messages' => $this->chatMessages($training, $meetingCode),
            'attendance' => $this->attendanceData($training, $meetingCode),
        ]);
    }

    /**
     * Tabel presensi dari catatan meeting saja. Halaman meeting memuatnya ulang selama monitoring berjalan dan
     * begitu monitoring selesai, supaya yang diperiksa dan disimpan pelatih selalu catatan terbaru.
     */
    public function attendance(Request $request, Training $training): View
    {
        Gate::authorize('update', $training);
        abort_unless($training->attendanceFromMeeting(), 404);

        [$currentMeeting, $meetingCode] = $this->selectMeeting($request, $training);

        return view('training.detail.meeting-attendance', [
            'training' => $training,
            'provider' => $training->meetingProvider(),
            'currentMeeting' => $currentMeeting,
            'meetingCode' => $meetingCode,
            'attendance' => $this->attendanceData($training, $meetingCode),
        ]);
    }

    /** Daftar chat publik saja, dimuat ulang halaman monitoring setiap ada chat baru yang tersimpan. */
    public function chat(Request $request, Training $training): View
    {
        Gate::authorize('update', $training);

        [, $meetingCode] = $this->selectMeeting($request, $training);

        return view('training.detail.meeting-chat', [
            'messages' => $this->chatMessages($training, $meetingCode),
        ]);
    }

    public function activity(Request $request, Training $training): View
    {
        Gate::authorize('update', $training);

        [$currentMeeting, $meetingCode] = $this->selectMeeting($request, $training);
        $account = $meetingCode === $currentMeeting && $training->hasMeetingMonitoring()
            ? $training->meetingAccount()->first()
            : null;

        return view('training.detail.meeting-activity', [
            'training' => $training,
            'meetingCode' => $meetingCode,
            ...$this->activityData(
                $request,
                $training,
                $meetingCode,
                $account === null ? null : $training->meetingMonitorRevision($account),
            ),
        ]);
    }

    /**
     * Data untuk bergabung ke rapat sebagai pemantau. Isinya ditentukan platform (mis. tanda tangan SDK Zoom).
     */
    public function join(Training $training): JsonResponse
    {
        Gate::authorize('update', $training);

        $account = $training->hasLiveMeetingMonitoring() ? $training->meetingAccount()->first() : null;
        abort_if($account === null, 409, 'Aktifkan monitoring dan pilih akun penyelenggara di pengaturan pelatihan.');

        $meetingCode = $training->meetingCode();
        abort_if($meetingCode === null, 404);

        return response()->json([
            ...$training->meetingProvider()->joinPayload($account, $meetingCode),
            'provider' => $training->meetingPlatform(),
            'meetingCode' => $meetingCode,
            'accountRevision' => $training->meetingMonitorRevision($account),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Tarik jam masuk dan keluar peserta dari API platform (Google Meet, Teams). Berjalan di antrean; hasilnya
     * muncul di riwayat aktivitas dan dikabarkan lewat notifikasi.
     */
    public function syncAttendance(Request $request, Training $training): RedirectResponse
    {
        Gate::authorize('update', $training);

        abort_unless($training->hasMeetingMonitoring(), 409, 'Aktifkan monitoring dan pilih akun penyelenggara di pengaturan pelatihan.');
        abort_unless($training->meetingCode() !== null && $training->meetingProvider()->supportsAttendanceSync(), 404);

        SyncMeetingAttendance::dispatch($request->user()->getKey(), $training->getKey());

        return to_route('training.meeting.show', $training)->with('info', SyncMeetingAttendance::QUEUED_MESSAGE);
    }

    /**
     * Cara presensi dan rentang waktu pencatatan.
     * Isian kosong kembali ke bawaannya (lihat Training::meetingOnTimeUntil() dan seterusnya).
     */
    public function updateRules(Request $request, Training $training): RedirectResponse
    {
        Gate::authorize('update', $training);

        $validated = $request->validate([
            ...Training::attendanceRuleValidation(),
            'meeting_on_time_until' => ['nullable', 'date_format:H:i'],
            'meeting_camera_from' => ['nullable', 'date_format:H:i'],
            'meeting_camera_until' => ['nullable', 'date_format:H:i'],
        ], attributes: [
            ...Training::attendanceRuleAttributes(),
            'meeting_on_time_until' => 'batas tepat waktu',
            'meeting_camera_from' => 'jam mulai hitungan kamera',
            'meeting_camera_until' => 'jam akhir hitungan kamera',
        ]);
        // Isian yang dikosongkan kembali ke bawaannya.
        $source = $validated['attendance_source'] ?? null;
        $rules = [
            'meeting_on_time_until' => $validated['meeting_on_time_until'] ?? null,
            'meeting_camera_from' => $validated['meeting_camera_from'] ?? null,
            'meeting_camera_until' => $validated['meeting_camera_until'] ?? null,
        ];

        $from = $rules['meeting_camera_from'] ?? substr((string) $training->start_time, 0, 5);
        if ($rules['meeting_camera_until'] !== null && $rules['meeting_camera_until'] <= $from) {
            throw ValidationException::withMessages([
                'meeting_camera_until' => "Jam akhir hitungan kamera harus setelah jam mulainya ({$from}).",
            ]);
        }

        // Tanpa monitoring (atau catatan yang sudah terekam) tidak ada yang bisa dijadikan presensi.
        if ($source === Training::ATTENDANCE_FROM_MEETING && ! $training->attendanceFromMeeting() && ! $training->meetingAttendanceAvailable()) {
            throw ValidationException::withMessages(['attendance_source' => $training->isOnline()
                ? 'Presensi dari catatan meeting memerlukan monitoring yang aktif. Aktifkan monitoring dan pilih akun penyelenggara di pengaturan pelatihan.'
                : 'Presensi dari catatan meeting hanya untuk pelatihan online yang punya link meeting.']);
        }

        // Presensi dari meeting menyalakan presensi; form presensi di portal ikut tertutup (lihat Training::booted()).
        $training->update([
            ...$rules,
            ...match ($source) {
                Training::ATTENDANCE_FROM_MEETING => ['attendance_source' => $source, 'has_attendance' => true],
                Training::ATTENDANCE_MANUAL => ['attendance_source' => $source],
                default => [],
            },
        ]);

        return redirect()->back(fallback: route('training.meeting.show', $training))->with('success', 'Pengaturan presensi dan waktu pencatatan disimpan.');
    }

    /**
     * Simpan presensi yang sudah diperiksa pelatih dari catatan meeting (lihat MeetingAttendanceReport). Tiap peserta
     * membawa orang di rapat yang dipasangkan dengannya dan status hadirnya.
     */
    public function saveAttendance(Request $request, Training $training): RedirectResponse
    {
        Gate::authorize('update', $training);
        abort_unless($training->attendanceFromMeeting(), 409, 'Presensi pelatihan ini tidak diambil dari catatan meeting.');

        [, $meetingCode] = $this->selectMeeting($request, $training);
        $validated = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*' => ['array'],
            'rows.*.person' => ['present', 'nullable', 'string', 'max:128'],
            'rows.*.status' => ['sometimes', Rule::in(['hadir', 'tidak_hadir'])],
        ]);

        // Selama monitoring berjalan, lama di meeting dan kamera masih bertambah: yang tersimpan sekarang bisa keliru.
        if (MeetingAttendanceReport::isLive($training, $meetingCode)) {
            throw ValidationException::withMessages([
                'rows' => 'Monitoring masih berjalan, jadi catatan kehadiran masih bertambah. Klik Selesai Monitoring lebih dulu, lalu simpan presensinya.',
            ]);
        }

        $rows = collect($validated['rows'])
            ->filter(fn ($row, $id) => is_int($id) || ctype_digit((string) $id))
            ->mapWithKeys(fn (array $row, $id) => [(int) $id => [
                'person' => filled($row['person'] ?? null) ? (string) $row['person'] : null,
                'present' => isset($row['status']) ? $row['status'] === 'hadir' : filled($row['person'] ?? null),
            ]]);

        // Satu orang di rapat hanya untuk satu peserta, dan harus memang tercatat di rapat yang dipilih.
        $people = MeetingAttendanceReport::people($training, $meetingCode);
        $paired = $rows->pluck('person')->filter();
        if ($paired->diff(array_map('strval', array_keys($people)))->isNotEmpty()) {
            throw ValidationException::withMessages([
                'rows' => 'Ada nama di meeting yang sudah tidak tercatat di rapat ini. Muat ulang halaman, lalu periksa lagi.',
            ]);
        }
        if (($duplicate = $paired->duplicates()->first()) !== null) {
            throw ValidationException::withMessages([
                'rows' => '"'.$people[$duplicate]['name'].'" dipasangkan dengan lebih dari satu peserta. Satu nama di meeting hanya untuk satu peserta.',
            ]);
        }

        $saved = MeetingAttendanceReport::save($training, $meetingCode, $people, $rows->all());

        // Halaman kembali ke kartu presensi (jauh di bawah pesan atas halaman), jadi hasilnya ikut tampil di kartu itu.
        return redirect()->back(fallback: route('training.meeting.show', $training))
            ->with('success', "Presensi {$saved} peserta disimpan dari catatan meeting.")
            ->with('attendance_saved', $saved);
    }

    /**
     * Rekap kamera peserta menurut monitoring meeting, untuk diverifikasi di tabel rekap kamera halaman detail
     * pelatihan sebelum disimpan.
     */
    public function camera(Training $training): JsonResponse
    {
        Gate::authorize('update', $training);
        abort_unless($training->isOnline(), 404);

        return response()->json([
            'camera_participants' => MeetingCameraReport::forTraining($training),
        ]);
    }

    /**
     * Data kartu Presensi dari meeting: pasangan nama (MeetingAttendanceReport::forMeeting()),
     * pesertanya, apakah rapat ini sudah punya catatan, dan rapat lain pelatihan ini yang punya catatan (mis.
     * tautannya diganti setelah sesi). Null bila presensi pelatihan ini tidak dari meeting.
     *
     * @return array<string, mixed>|null
     */
    private function attendanceData(Training $training, string $meetingCode): ?array
    {
        if (! $training->attendanceFromMeeting()) {
            return null;
        }

        $recorded = TrainingMeetingMonitor::where('training_id', $training->id)
            ->distinct()
            ->orderBy('meeting_code')
            ->pluck('meeting_code')
            ->map(fn ($code) => (string) $code);

        return [
            ...MeetingAttendanceReport::forMeeting($training, $meetingCode),
            'participants' => $training->participants()->with('user:id,nama_lengkap,employee_id')->orderBy('id')->get(),
            'hasRecords' => $recorded->contains($meetingCode),
            'otherMeetings' => $recorded->reject(fn (string $code) => $code === $meetingCode)->values()->all(),
        ];
    }

    /** @return array{?string, string, list<string>} */
    private function selectMeeting(Request $request, Training $training): array
    {
        $current = $training->meetingCode();
        $history = TrainingMeetingMonitor::where('training_id', $training->id)
            ->select(['meeting_code', 'started_at as recorded_at'])
            ->unionAll(TrainingMeetingChatMessage::where('training_id', $training->id)
                ->select(['meeting_code', 'created_at as recorded_at']));
        $historicalCodes = DB::query()
            ->fromSub($history, 'meeting_history')
            ->groupBy('meeting_code')
            ->orderByRaw('MAX(recorded_at) DESC')
            ->orderBy('meeting_code')
            ->pluck('meeting_code')
            ->map(fn ($code) => (string) $code)
            ->all();
        $options = $current === null
            ? $historicalCodes
            : array_values(array_unique([$current, ...$historicalCodes]));
        $selected = $request->query('meeting') ?? ($options[0] ?? null);
        abort_unless(is_string($selected) && in_array($selected, $options, true), 404);

        return [$current, $selected, $options];
    }

    private function chatMessages(Training $training, string $meetingCode): LengthAwarePaginator
    {
        return TrainingMeetingChatMessage::query()
            ->where('training_id', $training->id)
            ->where('meeting_code', $meetingCode)
            ->orderBy('id')
            ->paginate(30, pageName: 'chat')
            ->withPath(route('training.meeting.show', $training))
            ->withQueryString()
            ->appends('meeting', $meetingCode)
            ->fragment('meeting-chat');
    }

    private function activityData(Request $request, Training $training, string $meetingCode, ?string $monitorRevision): array
    {
        // Kartu Riwayat aktivitas punya dua tampilan: daftar kejadian (bawaan) dan ringkasan per peserta.
        $log = new MeetingActivityTable($request, $training, $meetingCode);
        $summary = $request->query(MeetingHistoryTable::VIEW_NAME) === MeetingHistoryTable::VIEW_PARTICIPANTS
            ? new MeetingParticipantTable($request, $training, $meetingCode)
            : null;
        $table = $summary ?? $log;

        return [
            'table' => $table,
            'rows' => $table->rows(),
            'perParticipant' => $summary !== null,
            'tabs' => [
                ...$log->tabs(current: $summary === null),
                [
                    'key' => MeetingHistoryTable::VIEW_PARTICIPANTS,
                    'label' => 'Per peserta',
                    'icon' => 'fas fa-users',
                    'url' => $table->viewUrl(MeetingHistoryTable::VIEW_PARTICIPANTS),
                    'active' => $summary !== null,
                    ...($summary === null ? [] : ['count' => $summary->total()]),
                ],
            ],
            'monitors' => TrainingMeetingMonitor::query()
                ->where('training_id', $training->id)
                ->where('meeting_code', $meetingCode)
                ->orderByDesc('started_at')
                ->limit(10)
                ->get(),
            'monitorRevision' => $monitorRevision,
        ];
    }
}
