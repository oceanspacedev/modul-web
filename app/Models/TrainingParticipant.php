<?php

namespace App\Models;

use App\Enums\CameraStatus;
use App\Enums\TrainingStatus;
use App\Support\Meetings\MeetingAttendanceReport;
use App\Support\Meetings\MeetingCameraReport;
use App\Support\StorageUrl;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TrainingParticipant extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** Status untuk portal, daftar peserta dan laporan. Nilai tes dan kamera tidak dapat menetapkan kehadiran. */
    public function attendanceLabel(Training $training): string
    {
        if ($this->attendance_status === 'hadir') {
            return 'Hadir';
        }
        if ($training->attendanceFromMeeting()) {
            return $this->attendance_status === 'tidak_hadir' ? 'Tidak Hadir' : 'Belum Direkap';
        }
        if ($this->attendance_status === 'pending' && ! $training->portalAttendanceEnded()) {
            return 'Belum Absen';
        }

        return $this->attendanceConflict() === null ? 'Tidak Hadir' : 'Perlu dicek';
    }

    public function attendanceConflict(): ?string
    {
        if ($this->attendance_details['reviewed'] ?? false) {
            return null;
        }

        return match (true) {
            filled($this->attendance_proof), filled($this->attendance_answers) => 'Ada bukti presensi',
            $this->pretestResult !== null, $this->quizResult !== null => 'Ada hasil tes',
            $this->evaluation !== null => 'Evaluasi sudah diisi',
            in_array($this->camera_status, [CameraStatus::OnCam, CameraStatus::Partial], true) => 'Kamera sempat menyala',
            default => null,
        };
    }

    /** Padanan attendanceLabel untuk filter dan hitungan langsung tanpa memuat jawaban peserta. */
    public static function attendanceSql(Training $training, bool $final = false): string
    {
        if (! $training->has_attendance || $training->attendanceFromMeeting()) {
            return 'training_participants.attendance_status';
        }

        $pending = ! $final && ! $training->portalAttendanceEnded() ? "WHEN attendance_status = 'pending' THEN 'pending'" : '';

        // "= true", bukan "= 1": di MySQL nilai JSON true tidak sama dengan angka 1 (di SQLite sama), jadi "= 1" membuat
        // peserta yang sudah dikonfirmasi pelatih tetap terhitung "Perlu dicek" di produksi sementara tesnya lolos.
        return "CASE WHEN attendance_status = 'hadir' THEN 'hadir'
            {$pending}
            WHEN json_extract(attendance_details, '$.reviewed') = true THEN 'tidak_hadir'
            WHEN nullif(attendance_proof, '') IS NOT NULL
                OR cast(attendance_answers AS CHAR) NOT IN ('[]', '{}', 'null')
                OR camera_status IN ('on_cam', 'partial')
                OR EXISTS (SELECT 1 FROM training_quiz_results WHERE training_participant_id = training_participants.id)
                OR EXISTS (SELECT 1 FROM training_evaluations WHERE training_participant_id = training_participants.id)
            THEN 'review' ELSE 'tidak_hadir' END";
    }

    public function attendanceBarrier(Training $training): ?string
    {
        if (! $training->has_attendance || $training->attendanceFromMeeting() || $this->attendance_status === 'hadir') {
            return null;
        }

        return $this->attendance_status === 'pending' && ! $training->portalAttendanceEnded()
            ? 'Konfirmasi Hadir di langkah Presensi terlebih dahulu.'
            : 'Langkah ini hanya untuk peserta yang hadir. Hubungi pemateri jika presensi Anda keliru.';
    }

    /** Awalan catatan presensi yang ditulis saat peserta Full Off Cam ditandai tidak hadir dari Rekap Kamera. */
    public const CAMERA_NOTE_PREFIX = 'Rekap kamera: ';

    /** Catatan presensi saat pelatih mengubah presensi yang dicatat sistem tanpa menulis alasannya sendiri. */
    public const MANUAL_NOTE = 'Diubah manual oleh pelatih';

    /** Kolom yang dikosongkan saat presensi dari catatan meeting dibatalkan (peserta kembali belum direkap). */
    public const NO_MEETING_ATTENDANCE = [
        'attendance_meeting_name' => null,
        'attendance_meeting_code' => null,
        'attendance_details' => null,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attended_at' => 'datetime',
            'attendance_details' => 'array',
            'wa_sent_at' => 'datetime',
            'portal_first_opened_at' => 'datetime',
            'portal_last_opened_at' => 'datetime',
            'portal_open_count' => 'integer',
            'camera_recorded_at' => 'datetime',
            'camera_status' => CameraStatus::class,
            'camera_on_percent' => 'integer',
            'attendance_answers' => 'array',
        ];
    }

    /**
     * Catatan presensinya kosong atau ditulis sistem (dari catatan meeting, rekap kamera, atau perubahan manual tanpa
     * alasan), jadi boleh diganti catatan baru. Alasan yang ditulis peserta atau pelatih sendiri tidak pernah ditimpa.
     */
    public function attendanceNoteIsReplaceable(): bool
    {
        return blank($this->attendance_notes) || Str::startsWith((string) $this->attendance_notes, [
            MeetingAttendanceReport::NOTE_PREFIX, self::CAMERA_NOTE_PREFIX, self::MANUAL_NOTE,
        ]);
    }

    /**
     * Ketepatan waktu masuk meeting saat presensi disimpan dari catatan meeting: "Tepat waktu" atau "Terlambat N
     * menit"; null bila presensinya bukan dari catatan meeting atau jam masuknya tidak diketahui.
     */
    public function meetingPunctuality(): ?string
    {
        return match ($this->attendance_details['on_time'] ?? null) {
            true => 'Tepat waktu',
            false => 'Terlambat '.($this->attendance_details['late_minutes'] ?? 0).' menit',
            default => null,
        };
    }

    /** Lama tercatat di meeting saat presensi disimpan dari catatan meeting, dalam menit; null bila bukan dari sana. */
    public function meetingMinutes(): ?int
    {
        $seconds = $this->attendance_details['seconds'] ?? null;

        return $seconds === null ? null : intdiv((int) $seconds, 60);
    }

    /**
     * Alasan peserta dihitung tidak hadir saat presensinya disimpan dari catatan meeting, untuk ditampilkan ke peserta
     * di portal: tidak tercatat di meeting, atau keputusan pemateri. Null bila peserta hadir atau presensinya bukan
     * dari catatan meeting.
     */
    public function meetingAbsenceReason(string $platformLabel): ?string
    {
        if ($this->attendance_status !== 'tidak_hadir' || $this->attendance_meeting_code === null) {
            return null;
        }

        return $this->attendance_details === null
            ? "tidak tercatat di {$platformLabel}"
            : 'ditandai tidak hadir oleh pemateri';
    }

    public function reportCameraStatus(Training $training): ?CameraStatus
    {
        if (! $training->isOnline()) {
            return null;
        }

        return $this->camera_status ?? ($training->attendanceFromMeeting()
            ? CameraStatus::tryFrom((string) ($this->attendance_details['camera_status'] ?? ''))
            : null);
    }

    private function monitoredCameraLabel(): ?string
    {
        $details = $this->attendance_details;
        if (! isset($details['camera_off_seconds'], $details['camera_off_count'], $details['seconds'])) {
            return null;
        }

        // Koreksi pelatih yang berbeda dari rekaman tidak memiliki durasi terukur.
        if ($this->camera_status !== null && $this->camera_status->value !== ($details['camera_status'] ?? null)) {
            return null;
        }

        return MeetingCameraReport::offCamLabel($details['camera_off_seconds'], $details['camera_off_count'], $details['seconds']);
    }

    public function reportCameraLabel(Training $training): ?string
    {
        $recorded = $training->attendanceFromMeeting() ? $this->monitoredCameraLabel() : null;

        return $recorded ?? $this->reportCameraStatus($training)?->reportLabel();
    }

    /**
     * Kamera peserta untuk rekap presensi dari catatan meeting: rekap kamera yang disimpan pelatih bila ada, kalau
     * tidak kamera yang terekam saat presensinya disimpan. Null bila tidak ada data kamera.
     */
    public function meetingCameraSummary(): ?string
    {
        $status = CameraStatus::tryFrom((string) ($this->attendance_details['camera_status'] ?? ''));

        return $this->monitoredCameraLabel() ?? $this->cameraSummary()
            ?? ($status === null ? null : $status->label().' ('.($this->attendance_details['camera_percent'] ?? 0).'% on cam)');
    }

    /** Rekap kamera untuk tampilan dan export, mis. "Tidak Full On Cam (40% on cam)"; null bila belum direkap. */
    public function cameraSummary(): ?string
    {
        if ($this->camera_status === null) {
            return null;
        }

        return $this->camera_status->label().($this->camera_on_percent !== null ? ' ('.$this->camera_on_percent.'% on cam)' : '');
    }

    /**
     * Daftarkan user sebagai peserta baru dengan token link portal sendiri.
     */
    public static function createFor(Training $training, int $userId): self
    {
        return $training->participants()->create([
            'user_id' => $userId,
            'token' => Str::random(40).'_'.time(),
            'attendance_status' => 'pending',
        ]);
    }

    /**
     * Keluarkan peserta dari pelatihan beserta hasil pretest/posttest dan evaluasinya. Link portalnya ikut tidak
     * berlaku, dan peserta tidak lagi ikut rekap nilai maupun pengingat WhatsApp.
     */
    public function remove(): void
    {
        $files = $this->attendanceFiles();

        DB::transaction(function (): void {
            TrainingQuizResult::where('training_participant_id', $this->id)->delete();
            TrainingEvaluation::where('training_participant_id', $this->id)->delete();
            TrainingWaLog::where('training_participant_id', $this->id)->delete();
            TrainingPortalOpen::where('training_participant_id', $this->id)->delete();
            $this->delete();
        });

        // Foto bukti presensi ikut dihapus setelah barisnya benar-benar terhapus.
        self::deleteFiles($files);
    }

    /** Riwayat buka link terbaru yang dimuat per peserta di halaman detail; jumlahnya tetap dari portal_open_count. */
    public const PORTAL_OPENS_SHOWN = 30;

    /**
     * Riwayat link portal dibuka, terbaru dulu.
     */
    public function portalOpens()
    {
        return $this->hasMany(TrainingPortalOpen::class, 'training_participant_id')->latest('created_at')->latest('id');
    }

    /**
     * Catat peserta membuka satu halaman portalnya. Tidak dicatat: pratinjau link otomatis, orang lain yang sedang
     * login (pemateri/admin memeriksa link peserta), dan muat ulang halaman yang sama dari perangkat yang sama dalam
     * TrainingPortalOpen::REPEAT_SECONDS. Mengembalikan true bila tercatat sebagai satu kali buka.
     */
    public function recordPortalOpen(Request $request, string $page): bool
    {
        $viewer = $request->user();

        if (TrainingPortalOpen::isAutomated($request) || ($viewer !== null && (int) $viewer->getKey() !== (int) $this->user_id)) {
            return false;
        }

        $now = now();
        $ip = $request->ip();
        $agent = Str::limit((string) $request->userAgent(), 250, '');
        $last = $this->portalOpens()->first();

        if ($last !== null && $last->page === $page && $last->ip_address === $ip && $last->user_agent === $agent
            && $last->created_at->gt($now->copy()->subSeconds(TrainingPortalOpen::REPEAT_SECONDS))) {
            return false;
        }

        $this->portalOpens()->create(['page' => $page, 'ip_address' => $ip, 'user_agent' => $agent, 'created_at' => $now]);

        // Diperbarui langsung di database (tanpa menyentuh updated_at) supaya dua tab yang dibuka bersamaan tetap
        // terhitung dua dan waktu pertama tidak tertimpa.
        static::whereKey($this->getKey())->toBase()->update([
            'portal_first_opened_at' => DB::raw('coalesce(portal_first_opened_at, '.DB::getPdo()->quote($now->toDateTimeString()).')'),
            'portal_last_opened_at' => $now,
            'portal_open_count' => DB::raw('portal_open_count + 1'),
        ]);

        return true;
    }

    /**
     * Riwayat undangan WhatsApp, terbaru dulu.
     */
    public function waLogs()
    {
        return $this->hasMany(TrainingWaLog::class, 'training_participant_id')->latest('created_at')->latest('id');
    }

    /**
     * Catat satu percobaan undangan WhatsApp ke riwayat peserta.
     */
    public function logWa(string $channel, bool $success, ?string $detail = null, ?string $phone = null, ?int $sentBy = null): TrainingWaLog
    {
        return $this->waLogs()->create([
            'channel' => $channel,
            'success' => $success,
            'detail' => $detail === null ? null : Str::limit($detail, 250, ''),
            'phone' => $phone,
            'sent_by' => $sentBy,
            'created_at' => now(),
        ]);
    }

    /**
     * Hitungan riwayat undangan per peserta untuk daftar peserta, dihitung database supaya tetap benar walaupun
     * riwayat yang dimuat ke halaman dibatasi.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithWaSummary($query): void
    {
        $auto = fn (bool $success) => fn ($logs) => $logs->where('channel', TrainingWaLog::CHANNEL_AUTO)->where('success', $success);

        $query
            ->withCount([
                'waLogs as wa_auto_success_count' => $auto(true),
                'waLogs as wa_auto_failed_count' => $auto(false),
                'waLogs as wa_manual_count' => fn ($logs) => $logs->where('channel', TrainingWaLog::CHANNEL_MANUAL),
            ])
            ->withMax(['waLogs as wa_last_auto_success_at' => $auto(true)], 'created_at')
            ->withMax(['waLogs as wa_last_auto_failed_at' => $auto(false)], 'created_at');
    }

    /**
     * Ringkasan riwayat undangan: berapa kali kiriman otomatis berhasil/gagal dan kapan terakhirnya, serta berapa
     * kali kirim manual dibuka. Butuh scope withWaSummary.
     *
     * @return array{autoSuccess: int, autoFailed: int, manual: int, lastAutoSuccess: ?Carbon, lastAutoFailed: ?Carbon}
     */
    public function waSummary(): array
    {
        return [
            'autoSuccess' => (int) $this->wa_auto_success_count,
            'autoFailed' => (int) $this->wa_auto_failed_count,
            'manual' => (int) $this->wa_manual_count,
            'lastAutoSuccess' => $this->wa_last_auto_success_at ? Carbon::parse($this->wa_last_auto_success_at) : null,
            'lastAutoFailed' => $this->wa_last_auto_failed_at ? Carbon::parse($this->wa_last_auto_failed_at) : null,
        ];
    }

    /** Riwayat terbaru yang dimuat per peserta di halaman detail; hitungannya tetap dari seluruh riwayat. */
    public const WA_LOGS_SHOWN = 30;

    /** Status WhatsApp yang menandai pengiriman otomatis (WAGHub) gagal. */
    public const WA_FAILED_PREFIXES = ['Gagal', 'Error'];

    /**
     * Peserta yang undangan WhatsApp otomatisnya gagal terkirim.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaFailed($query): void
    {
        $query->where(function ($failed): void {
            foreach (self::WA_FAILED_PREFIXES as $prefix) {
                $failed->orWhere('wa_status', 'like', $prefix.'%');
            }
        });
    }

    public function waFailed(): bool
    {
        return Str::startsWith((string) $this->wa_status, self::WA_FAILED_PREFIXES);
    }

    /**
     * Status undangan WhatsApp untuk daftar peserta. Status terakhir didahulukan: kiriman ulang yang gagal tampil
     * gagal walaupun kiriman sebelumnya pernah terkirim.
     *
     * @return array{label: string, kind: 'success'|'danger'|'warning'|'idle', detail: string|null}
     */
    public function waState(): array
    {
        $sentAt = $this->wa_sent_at?->timezone(config('app.timezone'))->isoFormat('D MMM, HH:mm');

        return match (true) {
            $this->waFailed() => [
                'label' => 'Gagal kirim',
                'kind' => 'danger',
                'detail' => trim(Str::after((string) $this->wa_status, ':')).($sentAt ? " (terakhir terkirim {$sentAt})" : ''),
            ],
            $this->wa_status === 'Dalam antrean' => ['label' => 'Dalam antrean', 'kind' => 'warning', 'detail' => 'Sedang dikirim oleh WAGHub di latar belakang.'],
            $this->wa_sent_at !== null => [
                'label' => "Terkirim {$sentAt}",
                'kind' => 'success',
                'detail' => str_contains((string) $this->wa_status, 'Simulasi') ? 'Simulasi: token WAGHub belum diisi, pesan hanya dicatat di log.' : null,
            ],
            default => ['label' => 'Belum dikirim', 'kind' => 'idle', 'detail' => null],
        };
    }

    public function training()
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Hasil posttest (kuis utama) peserta.
     */
    public function quizResult()
    {
        return $this->hasOne(TrainingQuizResult::class, 'training_participant_id')
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('phase', Training::PHASE_POSTTEST));
    }

    public function pretestResult()
    {
        return $this->hasOne(TrainingQuizResult::class, 'training_participant_id')
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('phase', Training::PHASE_PRETEST));
    }

    public function evaluation()
    {
        return $this->hasOne(TrainingEvaluation::class, 'training_participant_id');
    }

    public function resultFor(string $phase): ?TrainingQuizResult
    {
        return $phase === Training::PHASE_PRETEST ? $this->pretestResult : $this->quizResult;
    }

    /**
     * Kapan peserta membuka halaman pengisian (pretest, posttest, atau form evaluasi) yang lalu ia kirim pada
     * $submittedAt, menurut riwayat buka link portal: pembukaan halaman itu yang terakhir sebelum kiriman. Halaman
     * yang dimuat ulang berturut-turut dihitung dari pembukaan pertamanya. Pembukaan yang lebih lama dan sudah
     * diselingi halaman lain tidak ikut, jadi mengerjakan ulang dan hasil yang di-reset pemateri mendapat waktu
     * mulainya sendiri. Null bila pembukaannya tidak tercatat. Butuh relasi portalOpens (terbaru dulu).
     */
    public function fillStartedAt(string $page, ?DateTimeInterface $submittedAt): ?Carbon
    {
        if ($submittedAt === null) {
            return null;
        }

        $startedAt = null;
        foreach ($this->portalOpens as $open) {
            if ($open->created_at->gt($submittedAt)) {
                continue;
            }

            if ($open->page !== $page) {
                if ($startedAt !== null) {
                    break;
                }

                continue;
            }

            $startedAt = $open->created_at;
        }

        return $startedAt;
    }

    /**
     * Waktu mulai hasil pretest/posttest yang nilainya dipakai: saat peserta membuka halaman soalnya. Bila pembukaan
     * itu tidak tercatat (mis. dikerjakan di perangkat tempat orang lain sedang login), dipakai saat peserta menekan
     * Mulai menurut jam perangkatnya. Null bila belum mengerjakan atau keduanya tidak tercatat.
     */
    public function quizStartedAt(string $phase): ?Carbon
    {
        $result = $this->resultFor($phase);
        $page = $phase === Training::PHASE_PRETEST ? TrainingPortalOpen::PAGE_PRETEST : TrainingPortalOpen::PAGE_POSTTEST;

        return $this->fillStartedAt($page, $result?->submitted_at) ?? $result?->deviceStartedAt();
    }

    /** Saat peserta membuka form evaluasi yang lalu ia kirim; null bila belum mengisi atau pembukaannya tidak tercatat. */
    public function evaluationStartedAt(): ?Carbon
    {
        return $this->fillStartedAt(TrainingPortalOpen::PAGE_EVALUATION, $this->evaluation?->submitted_at);
    }

    /**
     * Langkah peserta berikutnya untuk daftar "Pelatihan Saya", apa pun isi pelatihannya (pretest saja, posttest saja,
     * keduanya, hanya evaluasi, atau hanya sesi). Butuh relasi training, quizResult, pretestResult, dan evaluation.
     *
     * @return array{label: string, kind: 'action'|'done'|'idle'}
     */
    public function nextStep(): array
    {
        $training = $this->training;

        if ($training->status === TrainingStatus::Cancelled) {
            return ['label' => 'Dibatalkan', 'kind' => 'idle'];
        }

        // Langkah pertama yang bisa dikerjakan sekarang, menurut urutan yang diatur pemateri. Setelah semua tugas
        // selesai hanya presensi yang masih ditagih.
        $finished = $this->hasFinishedTasks();
        foreach ($training->portalSteps() as $step) {
            $label = $this->pendingStepLabel($step);
            if ($label !== null && (! $finished || $step === Training::STEP_ATTENDANCE)) {
                return ['label' => $label, 'kind' => 'action'];
            }
        }

        return match (true) {
            $finished => ['label' => 'Selesai', 'kind' => 'done'],
            $training->status === TrainingStatus::Completed => ['label' => 'Selesai', 'kind' => 'idle'],
            // Tidak ada yang perlu dikerjakan di portal: cukup mengikuti sesinya.
            ! $training->hasQuiz() && ! $training->has_attendance && ! $training->hasEvaluationForm() => ['label' => 'Ikuti sesi', 'kind' => 'idle'],
            default => ['label' => 'Menunggu pemateri', 'kind' => 'idle'],
        };
    }

    /**
     * Yang harus dikerjakan peserta pada sebuah langkah saat ini; null bila langkah itu belum dibuka atau sudah
     * dikerjakan.
     */
    private function pendingStepLabel(string $step): ?string
    {
        $training = $this->training;
        if (in_array($step, [Training::STEP_EVALUATION, Training::STEP_POSTTEST], true) && $this->attendanceBarrier($training)) {
            return null;
        }
        $quizName = $training->has_pretest ? 'posttest' : 'kuis';

        return match ($step) {
            Training::STEP_ATTENDANCE => $training->isAttendanceOpen() && $this->attendance_status === 'pending' ? 'Isi presensi' : null,
            Training::STEP_PRETEST => $training->isPhaseActive(Training::PHASE_PRETEST) && $this->pretestResult === null ? 'Kerjakan pretest' : null,
            // Selama posttest terbuka, evaluasi yang wajib diisi sebelumnya ditagih lewat langkah posttest.
            Training::STEP_EVALUATION => $training->awaitsEvaluationFrom($this) && $training->isEvaluationOpen()
                && $this->pendingStepLabel(Training::STEP_POSTTEST) === null
                ? 'Isi evaluasi'
                : null,
            Training::STEP_POSTTEST => match (true) {
                ! $training->isPhaseActive(Training::PHASE_POSTTEST) || $this->quizResult !== null => null,
                $training->requiresEvaluationBeforePosttest($this) => "Isi evaluasi, lalu kerjakan {$quizName}",
                default => "Kerjakan {$quizName}",
            },
            default => null,
        };
    }

    /**
     * Semua yang diminta pelatihan ini dari peserta sudah dikerjakan: posttest, pretest (bila tanpa posttest), dan
     * form evaluasi yang ada; tanpa semuanya, cukup presensi (bila dipakai).
     */
    public function hasFinishedTasks(): bool
    {
        $training = $this->training;

        if ($training->has_posttest) {
            if ($this->quizResult === null) {
                return false;
            }

            // Form evaluasi punya jam sendiri, jadi posttest bisa selesai tanpa evaluasi (jam evaluasinya belum tiba
            // atau sudah lewat). Di urutan mana pun, form yang ada masih harus diisi.
            return ! $training->hasEvaluationForm() || $this->evaluation !== null;
        }

        $hasEvaluation = $training->hasEvaluationForm();
        if (! $training->has_pretest && ! $hasEvaluation) {
            return $training->has_attendance && $this->attendance_status !== 'pending';
        }

        return (! $training->has_pretest || $this->pretestResult !== null) && (! $hasEvaluation || $this->evaluation !== null);
    }

    /**
     * Jawaban form presensi untuk satu kolom: teks/pilihan, atau path foto untuk kolom foto.
     */
    public function attendanceAnswerTo(TrainingEvaluationQuestion $field): ?string
    {
        $value = $this->attendance_answers[$field->id] ?? null;

        return $value === null ? null : (string) $value;
    }

    /**
     * Semua file presensi peserta: foto bukti lama dan foto dari kolom foto form presensi. Foto ditandai dengan awalan
     * folder fotonya, jadi kolom yang sudah dihapus tetap ikut terbawa.
     *
     * @return list<string>
     */
    public function attendanceFiles(): array
    {
        $answers = array_filter(
            array_values($this->attendance_answers ?? []),
            fn ($value) => is_string($value) && str_starts_with($value, TrainingEvaluationQuestion::PHOTO_DIRECTORY.'/'),
        );

        return array_values(array_filter([$this->attendance_proof, ...$answers]));
    }

    /**
     * Kosongkan isian presensi (foto bukti dan jawaban form) beserta filenya; pemanggil menyimpan perubahan status.
     *
     * @return array{attendance_proof: null, attendance_answers: null}
     */
    public function clearAttendanceFiles(): array
    {
        self::deleteFiles($this->attendanceFiles());

        return ['attendance_proof' => null, 'attendance_answers' => null];
    }

    /**
     * @param  list<string>  $paths
     */
    private static function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (Storage::exists($path)) {
                Storage::delete($path);
            }
        }
    }

    public function getAttendanceProofUrlAttribute()
    {
        return $this->attendance_proof ? StorageUrl::for($this->attendance_proof) : null;
    }
}
