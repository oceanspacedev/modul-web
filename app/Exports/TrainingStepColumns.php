<?php

namespace App\Exports;

use App\Models\Training;
use App\Models\TrainingEvaluationQuestion;
use App\Models\TrainingParticipant;
use App\Models\TrainingQuizResult;
use App\Support\StorageUrl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Kolom rekap per langkah peserta (presensi, pretest, form evaluasi, posttest), dipakai sheet rincian rekap satu
 * pelatihan (TrainingStepSheet di TrainingRekapWorkbook, rinci) dan rekap nilai gabungan (TrainingScoresSheet,
 * ringkas). Hanya langkah yang dipakai pelatihan yang mendapat kolom, dalam Urutan Langkah Peserta. Pretest dan
 * posttest memakai kolom yang sama, dan kolomnya mengikuti soal yang dibuat: fase tanpa soal essay cukup satu kolom
 * nilai, tanpa kolom PG/essay terpisah. Langkah sesi tidak punya kolom.
 */
class TrainingStepColumns
{
    private const PHASES = [
        Training::STEP_PRETEST => [Training::PHASE_PRETEST, 'Pretest'],
        Training::STEP_POSTTEST => [Training::PHASE_POSTTEST, 'Posttest'],
    ];

    /** Kolom rekap rinci untuk presensi yang diambil dari catatan meeting (Training::attendanceFromMeeting()). */
    public const MEETING_ATTENDANCE_HEADINGS = ['Jam Masuk Meeting', 'Ketepatan Waktu', 'Lama di Meeting (menit)', 'Kamera', 'Nama di Meeting'];

    public static function uses(Training $training, string $step): bool
    {
        return match ($step) {
            Training::STEP_ATTENDANCE => (bool) $training->has_attendance,
            Training::STEP_PRETEST => (bool) $training->has_pretest,
            Training::STEP_EVALUATION => $training->hasEvaluationForm(),
            Training::STEP_POSTTEST => (bool) $training->has_posttest,
            default => false,
        };
    }

    /**
     * Fase langkah ini (pretest/posttest) memakai soal essay, atau sudah ada hasil yang essay-nya dinilai/menunggu
     * (soalnya bisa saja dihapus belakangan). Butuh relasi questions dan hasil kuis peserta.
     */
    public static function hasEssay(Training $training, string $step): bool
    {
        if (! isset(self::PHASES[$step]) || ! self::uses($training, $step)) {
            return false;
        }

        $phase = self::PHASES[$step][0];

        return $training->questionsFor($phase)->contains(fn ($question) => $question->type === 'essay')
            || $training->participants->contains(fn (TrainingParticipant $participant) => in_array($participant->resultFor($phase)?->essay_status, ['graded', 'pending'], true));
    }

    /**
     * @param  bool  $detailed  rekap satu pelatihan: ditambah waktu/bukti presensi (atau dasar presensi dari catatan
     *                          meeting), catatan essay, aktivitas, status pengiriman, serta waktu mulai kuis
     * @param  bool  $essay  fase ini punya soal essay: nilai dipecah menjadi PG, essay, dan akhir
     * @param  Training|null  $training  rekap rinci presensi: satu kolom tambahan per kolom form presensinya
     * @return list<string>
     */
    public static function headings(string $step, bool $detailed = false, bool $essay = false, ?Training $training = null): array
    {
        if (isset(self::PHASES[$step])) {
            $label = self::PHASES[$step][1];

            return [
                "Status {$label}",
                ...($essay
                    ? ["Nilai PG {$label} (0-100)", "Status Essay {$label}", "Nilai Essay {$label} (0-100)", "Nilai Akhir {$label} (0-100)"]
                    : ["Nilai {$label} (0-100)"]),
                ...($essay && $detailed ? ["Catatan Essay {$label}"] : []),
                ...($detailed ? ["Keterangan {$label}", "Status Pengiriman {$label}", "Waktu Mulai {$label}"] : []),
                "Waktu Submit {$label}",
            ];
        }

        return match ($step) {
            Training::STEP_ATTENDANCE => match (true) {
                ! $detailed => ['Kehadiran'],
                // Presensi dari catatan meeting: dasar keputusannya, bukan bukti dan isian form portal.
                (bool) $training?->attendanceFromMeeting() => ['Status Kehadiran', ...self::MEETING_ATTENDANCE_HEADINGS],
                default => ['Status Kehadiran', 'Waktu Absen', $training?->isOnline() ? 'Bukti Screenshot' : 'Foto Kehadiran', ...self::attendanceFieldHeadings($training)],
            },
            Training::STEP_EVALUATION => ['Status Evaluasi', 'Rata-rata Evaluasi (1-5)', 'Waktu Submit Evaluasi'],
            default => [],
        };
    }

    /**
     * Isi kolom sebuah langkah untuk satu peserta; "-" di semua kolomnya bila pelatihannya tidak memakai langkah itu
     * (rekap gabungan). Nilai yang belum ada ditulis "-", bukan 0: nilai 0 berarti mengerjakan dan salah semua.
     * Butuh relasi quizResult, pretestResult, dan (bila ada form evaluasi) evaluation pada peserta; rekap rinci kuis
     * juga butuh portalOpens untuk waktu mulainya.
     *
     * @return list<string|float>
     */
    public static function cells(string $step, Training $training, TrainingParticipant $participant, bool $detailed = false, bool $essay = false): array
    {
        if (! self::uses($training, $step)) {
            return array_fill(0, count(self::headings($step, $detailed, $essay, $training)), '-');
        }

        if (isset(self::PHASES[$step])) {
            $phase = self::PHASES[$step][0];

            return self::phaseCells($participant->resultFor($phase), $detailed, $essay, $detailed ? $participant->quizStartedAt($phase) : null);
        }

        if ($step === Training::STEP_ATTENDANCE) {
            $fromMeeting = $training->attendanceFromMeeting();
            $camera = $participant->reportCameraLabel($training);
            $status = $participant->attendanceLabel($training);

            if ($detailed && $fromMeeting) {
                // Kamera punya kolom sendiri di sini, jadi tidak ditempel ke status.
                $firstAt = $participant->attendance_details['first_at'] ?? null;

                return [
                    $status,
                    $firstAt ? Carbon::parse($firstAt)->format('d-m-Y H:i') : '-',
                    $participant->meetingPunctuality() ?? '-',
                    $participant->meetingMinutes() ?? '-',
                    $camera ?? '-',
                    $participant->attendance_meeting_name ?? '-',
                ];
            }

            return $detailed ? [
                $camera && ! in_array($status, ['Tidak Hadir', 'Perlu dicek'], true) ? $status.' ('.$camera.')' : $status,
                $status === 'Hadir' ? ($participant->attended_at?->format('d-m-Y H:i') ?? '-') : '-',
                // File dibuka lama setelah export, jadi tautannya ditandatangani selama yang diizinkan S3.
                $participant->attendance_proof ? StorageUrl::for($participant->attendance_proof, StorageUrl::MAX_TTL_MINUTES) : '-',
                ...self::attendanceFields($training)->map(function (TrainingEvaluationQuestion $field) use ($participant) {
                    $answer = $participant->attendanceAnswerTo($field);

                    return match (true) {
                        $answer === null => '-',
                        $field->isPhoto() => StorageUrl::for($answer, StorageUrl::MAX_TTL_MINUTES),
                        default => $answer,
                    };
                })->all(),
            ] : [$status];
        }

        $evaluation = $participant->evaluation;
        $average = $evaluation?->average($training->evaluationQuestions);

        return [
            $evaluation ? 'Sudah Mengisi' : 'Belum Mengisi',
            $average !== null ? (float) $average : '-',
            $evaluation?->submitted_at?->format('d-m-Y H:i') ?? '-',
        ];
    }

    /**
     * Judul kolom rekap untuk tiap kolom form presensi pelatihan ini.
     *
     * @return list<string>
     */
    public static function attendanceFieldHeadings(?Training $training): array
    {
        return self::attendanceFields($training)->map(fn (TrainingEvaluationQuestion $field) => 'Presensi: '.$field->question)->all();
    }

    /**
     * Judul kolom rekap yang berisi tautan foto (bukti lama dan kolom foto form presensi), untuk dijadikan tautan.
     *
     * @return list<string>
     */
    public static function photoHeadings(Training $training): array
    {
        return [
            $training->isOnline() ? 'Bukti Screenshot' : 'Foto Kehadiran',
            ...self::attendanceFields($training)->filter->isPhoto()->map(fn (TrainingEvaluationQuestion $field) => 'Presensi: '.$field->question)->all(),
        ];
    }

    /**
     * Kolom form presensi yang ikut direkap. Butuh relasi attendanceFields (dimuat bila belum).
     *
     * @return Collection<int, TrainingEvaluationQuestion>
     */
    private static function attendanceFields(?Training $training): Collection
    {
        if ($training === null || ! $training->has_attendance) {
            return collect();
        }

        return $training->loadMissing('attendanceFields')->attendanceFields->values();
    }

    /**
     * @param  Carbon|null  $startedAt  rekap rinci: waktu mulai hasil ini (TrainingParticipant::quizStartedAt())
     * @return list<string|float>
     */
    private static function phaseCells(?TrainingQuizResult $result, bool $detailed, bool $essay, ?Carbon $startedAt = null): array
    {
        return [
            $result ? 'Sudah Mengerjakan' : 'Belum Mengerjakan',
            ...($essay ? [
                $result ? (float) ($result->mc_score ?? $result->score) : '-',
                match ($result?->essay_status) {
                    'graded' => 'Sudah Dinilai',
                    'pending' => 'Menunggu Dinilai',
                    default => 'Tidak Ada Essay',
                },
                $result && $result->essay_score !== null ? (float) $result->essay_score : '-',
            ] : []),
            $result ? (float) $result->score : '-',
            ...($essay && $detailed ? [$result ? ($result->essay_feedback ?? '-') : '-'] : []),
            ...($detailed ? [
                $result?->activityDescription() ?? '-',
                $result?->submissionLabel() ?? '-',
                $startedAt?->format('d-m-Y H:i') ?? '-',
            ] : []),
            $result?->submitted_at?->format('d-m-Y H:i') ?? '-',
        ];
    }
}
