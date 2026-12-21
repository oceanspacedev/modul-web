<?php

namespace App\Exports;

use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Support\TrainingRekapSummary;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Rekap satu pelatihan (tombol Ekspor Rekap). Yang perlu dibaca sekilas ada di depan, rinciannya di sheet sendiri:
 *
 * 1. Hasil Keseluruhan: satu baris ringkas per peserta, dikelompokkan per koordinator (TrainingSummarySheet).
 * 2. Satu sheet rincian per langkah yang dipakai pelatihan, dalam Urutan Langkah Peserta: Presensi, Hasil Pretest,
 *    Hasil Posttest (TrainingStepSheet), dan Evaluasi berisi jawaban formnya (TrainingEvaluationSheet). Sheet
 *    Evaluasi tetap ikut selama ada jawaban, walau formnya kemudian dimatikan.
 * 3. Chat Publik (TrainingChatSheet) memuat pesan dari semua sesi bila ada chat tersimpan dan peminta rekap
 *    boleh mengelola pelatihan.
 *
 * Data peserta mencakup karyawan yang sudah dinonaktifkan.
 */
class TrainingRekapWorkbook implements Export, WithMultipleSheets
{
    protected TrainingRekapSummary $summary;

    public function __construct(protected Training $training, private ?User $requester = null)
    {
        $training->load([
            'trainer', 'questions', 'attendanceFields', 'evaluationQuestions',
            'participants.user' => fn ($query) => $query->withTrashed()->with(['divisi', 'position', 'area', 'jabatan']),
            'participants.quizResult', 'participants.pretestResult', 'participants.evaluation',
            // Riwayat buka link: waktu mulai pretest, posttest, dan evaluasi. Cukup kolom yang dipakai untuk itu.
            'participants.portalOpens' => fn ($query) => $query->select(['id', 'training_participant_id', 'page', 'created_at']),
        ]);

        $this->summary = new TrainingRekapSummary($training);
    }

    public function sheets(): array
    {
        $training = $this->training;
        $withEvaluation = $training->has_evaluation
            || $training->participants->contains(fn (TrainingParticipant $participant) => $participant->evaluation !== null);

        $details = [];
        foreach ($training->portalStepOrder() as $step) {
            if ($step === Training::STEP_EVALUATION) {
                $details = [...$details, ...($withEvaluation ? [new TrainingEvaluationSheet($training, $this->summary->participants())] : [])];
            } elseif (isset(TrainingStepSheet::TITLES[$step]) && TrainingStepColumns::uses($training, $step)) {
                $details[] = new TrainingStepSheet($this->summary, $step);
            }
        }

        $withChat = $this->requester?->can('update', $training)
            && TrainingMeetingChatMessage::where('training_id', $training->id)->exists();

        return [
            new TrainingSummarySheet($this->summary),
            ...$details,
            ...($withChat ? [new TrainingChatSheet($training)] : []),
        ];
    }
}
