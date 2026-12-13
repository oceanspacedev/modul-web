<?php

namespace App\Support;

use App\Enums\CameraStatus;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan hasil satu pelatihan untuk rekap Excel-nya (TrainingRekapWorkbook): peserta dikelompokkan per koordinator
 * tim, dan tiap peserta mendapat daftar kekurangannya (tidak hadir, belum absen, belum mengerjakan kuis, kamera tidak
 * menyala penuh, ...).
 *
 * Koordinator diambil dari approval line (users.approval_id), mengikuti cara pelatih merekap per tim: atasan tertinggi
 * peserta yang juga peserta pelatihan ini. Peserta tanpa atasan di antara peserta tetapi membawahi peserta lain
 * menjadi koordinator timnya sendiri; selain itu koordinatornya atasan langsungnya, dan tanpa atasan ia tidak punya
 * koordinator.
 *
 * Memuat sendiri relasi yang dibutuhkan (peserta, user, hasil kuis, evaluasi).
 */
final class TrainingRekapSummary
{
    public const ABSENT = 'absent';

    public const NO_ATTENDANCE = 'no_attendance';

    public const LATE = 'late';

    public const CAMERA = 'camera';

    public const PRETEST = 'pretest';

    public const POSTTEST = 'posttest';

    public const EVALUATION = 'evaluation';

    /** Batas panjang rantai atasan yang ditelusuri; approval line yang melingkar berhenti lebih dulu. */
    private const MAX_DEPTH = 25;

    /** @var Collection<int, TrainingParticipant> peserta dalam urutan rekap: per koordinator, koordinatornya terakhir */
    private Collection $ordered;

    /** @var array<int, array{id: int, name: string}|null> koordinator per id peserta */
    private array $coordinators = [];

    /** @var array<int, array<string, string>> kekurangan per id peserta: jenis => teks */
    private array $issues = [];

    public function __construct(public readonly Training $training)
    {
        $training->loadMissing([
            'participants.user', 'participants.quizResult', 'participants.pretestResult',
            ...($training->hasEvaluationForm() ? ['participants.evaluation'] : []),
        ]);

        $this->resolveCoordinators();

        foreach ($training->participants as $participant) {
            $this->issues[$participant->id] = $this->issuesFor($participant);
        }

        // Per koordinator menurut namanya (tanpa koordinator paling akhir); di dalam tim menurut nama peserta, dengan
        // koordinatornya sendiri di baris terakhir timnya.
        $key = fn (TrainingParticipant $participant) => [
            $this->coordinators[$participant->id] === null,
            mb_strtolower($this->coordinators[$participant->id]['name'] ?? ''),
            $this->coordinators[$participant->id]['id'] ?? 0,
            $this->isCoordinator($participant),
            mb_strtolower((string) $participant->user?->nama_lengkap),
            $participant->id,
        ];
        $this->ordered = $training->participants
            ->sort(fn (TrainingParticipant $a, TrainingParticipant $b) => $key($a) <=> $key($b))
            ->values();
    }

    /**
     * Peserta dalam urutan rekap. Nomor urutnya (indeks + 1) sama di semua sheet.
     *
     * @return Collection<int, TrainingParticipant>
     */
    public function participants(): Collection
    {
        return $this->ordered;
    }

    public function coordinatorName(TrainingParticipant $participant): ?string
    {
        return $this->coordinators[$participant->id]['name'] ?? null;
    }

    /** Peserta ini koordinator timnya sendiri (barisnya ditandai di rekap). */
    public function isCoordinator(TrainingParticipant $participant): bool
    {
        return ($this->coordinators[$participant->id]['id'] ?? null) === (int) $participant->user_id;
    }

    /**
     * Kekurangan peserta menurut langkah yang dipakai pelatihan ini: jenis (konstanta class ini) => teksnya.
     *
     * @return array<string, string>
     */
    public function issues(TrainingParticipant $participant): array
    {
        return $this->issues[$participant->id] ?? [];
    }

    /** Peserta hadir, mengerjakan semua langkah, dan kameranya tidak bermasalah. */
    public function isComplete(TrainingParticipant $participant): bool
    {
        return $this->issues($participant) === [];
    }

    /**
     * Rata-rata nilai sebuah fase dari peserta yang mengerjakannya; null bila belum ada yang mengerjakan.
     *
     * @param  Collection<int, TrainingParticipant>|null  $participants  bawaan: semua peserta
     */
    public function average(string $phase, ?Collection $participants = null): ?float
    {
        $scores = ($participants ?? $this->training->participants)
            ->map(fn (TrainingParticipant $participant) => $participant->resultFor($phase)?->score)
            ->filter(fn ($score) => $score !== null);

        return $scores->isEmpty() ? null : round((float) $scores->avg(), 1);
    }

    /** Jumlah peserta yang sudah mengerjakan sebuah fase. */
    public function submitted(string $phase): int
    {
        return $this->training->participants->filter(fn (TrainingParticipant $participant) => $participant->resultFor($phase) !== null)->count();
    }

    /**
     * Tim dalam urutan rekap; tim tanpa koordinator (name null) paling akhir.
     *
     * @return list<array{name: string|null, participants: Collection<int, TrainingParticipant>}>
     */
    public function teams(): array
    {
        return $this->ordered
            ->groupBy(fn (TrainingParticipant $participant) => $this->coordinators[$participant->id]['id'] ?? 0)
            ->map(fn (Collection $participants) => ['name' => $this->coordinatorName($participants->first()), 'participants' => $participants->values()])
            ->values()
            ->all();
    }

    /**
     * Jenis kekurangan yang berlaku untuk pelatihan ini: jenis => judul kolomnya.
     *
     * @return array<string, string>
     */
    public function issueLabels(): array
    {
        $training = $this->training;
        $fromMeeting = $training->attendanceFromMeeting();

        return array_filter([
            self::ABSENT => $training->has_attendance ? 'Tidak Hadir' : null,
            self::NO_ATTENDANCE => $training->has_attendance ? ($fromMeeting ? 'Belum Direkap' : 'Belum Absen') : null,
            self::LATE => $fromMeeting ? 'Terlambat' : null,
            self::CAMERA => $training->isOnline() ? 'Tidak Full On Cam / Full Off Cam' : null,
            self::PRETEST => $training->has_pretest ? 'Belum Pretest' : null,
            self::POSTTEST => $training->has_posttest ? 'Belum Posttest' : null,
            self::EVALUATION => $training->hasEvaluationForm() ? 'Belum Isi Evaluasi' : null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function issuesFor(TrainingParticipant $participant): array
    {
        $training = $this->training;
        $fromMeeting = $training->attendanceFromMeeting();
        $issues = [];

        if ($training->has_attendance) {
            $status = $participant->attendanceLabel($training);
            if ($status !== 'Hadir') {
                return [$status === 'Tidak Hadir' ? self::ABSENT : self::NO_ATTENDANCE => $status];
            }
        }

        if ($fromMeeting && ($participant->attendance_details['on_time'] ?? null) === false) {
            $issues[self::LATE] = (string) $participant->meetingPunctuality();
        }

        $camera = $participant->reportCameraStatus($training);
        if (in_array($camera, [CameraStatus::Partial, CameraStatus::OffCam], true)) {
            $issues[self::CAMERA] = $camera->reportLabel();
        } elseif ($fromMeeting && $participant->attendance_details !== null && $camera === null) {
            $issues[self::CAMERA] = 'Data kamera tidak tersedia';
        }

        if ($training->has_pretest && $participant->pretestResult === null) {
            $issues[self::PRETEST] = 'Belum pretest';
        }
        if ($training->has_posttest && $participant->quizResult === null) {
            $issues[self::POSTTEST] = 'Belum posttest';
        }
        if ($training->hasEvaluationForm() && $participant->evaluation === null) {
            $issues[self::EVALUATION] = 'Belum isi evaluasi';
        }

        return $issues;
    }

    private function resolveCoordinators(): void
    {
        $participants = $this->training->participants;
        $names = $participants->filter(fn (TrainingParticipant $participant) => $participant->user !== null)
            ->mapWithKeys(fn (TrainingParticipant $participant) => [(int) $participant->user_id => (string) $participant->user->nama_lengkap])
            ->all();

        // Approval line seluruh user, termasuk yang nonaktif: rantai atasan tidak boleh putus di atasan yang bukan peserta.
        $parents = array_map(intval(...), DB::table('users')->whereNotNull('approval_id')->pluck('approval_id', 'id')->all());

        $top = [];
        $leads = [];
        foreach (array_keys($names) as $userId) {
            $seen = [$userId => true];
            $current = $userId;
            for ($depth = 0; $depth < self::MAX_DEPTH && isset($parents[$current]) && ! isset($seen[$parents[$current]]); $depth++) {
                $current = $parents[$current];
                $seen[$current] = true;
                if (isset($names[$current])) {
                    $top[$userId] = $current;
                    $leads[$current] = true;
                }
            }
        }

        $coordinatorIds = [];
        foreach (array_keys($names) as $userId) {
            $coordinatorIds[$userId] = $top[$userId] ?? (isset($leads[$userId]) ? $userId : ($parents[$userId] ?? null));
        }

        $outside = array_values(array_diff(array_filter(array_unique($coordinatorIds)), array_keys($names)));
        if ($outside !== []) {
            $names += User::withTrashed()->whereIn('id', $outside)->pluck('nama_lengkap', 'id')->all();
        }

        foreach ($participants as $participant) {
            $id = $coordinatorIds[(int) $participant->user_id] ?? null;
            $this->coordinators[$participant->id] = $id !== null && isset($names[$id]) ? ['id' => $id, 'name' => (string) $names[$id]] : null;
        }
    }
}
