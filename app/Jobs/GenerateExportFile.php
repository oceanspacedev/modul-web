<?php

namespace App\Jobs;

use App\Exports\DocumentRequestExport;
use App\Exports\LearningModuleQuestionsExport;
use App\Exports\LearningModuleRekapExport;
use App\Exports\OdAchievementExport;
use App\Exports\OdAchievementYearExport;
use App\Exports\OdWeeklyExport;
use App\Exports\ScoreRecapExport;
use App\Exports\TrainingEvaluationSheet;
use App\Exports\TrainingQuestionsExport;
use App\Exports\TrainingRekapWorkbook;
use App\Exports\UserExport;
use App\Models\LearningModule;
use App\Models\Training;
use App\Models\User;
use App\Notifications\BackgroundTaskFinished;
use App\Services\OdSheetImport;
use App\Support\OdWeek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Membuat file export Excel di disk "local" (folder exports/) lalu mengirim link unduhnya lewat notifikasi.
 * File dihapus otomatis oleh notifications:prune setelah EXPORT_TTL_DAYS hari.
 */
class GenerateExportFile extends BackgroundTask
{
    public const USERS = 'user-export';

    public const TRAINING = 'training-export';

    public const LEARNING_MODULE = 'learning-module-export';

    public const TRAINING_QUESTIONS = 'training-questions-export';

    public const LEARNING_MODULE_QUESTIONS = 'learning-module-questions-export';

    public const SCORES = 'score-recap-export';

    public const OD_WEEKLY = 'od-weekly-export';

    public const OD_ACHIEVEMENT = 'od-achievement-export';

    public const OD_ACHIEVEMENT_YEAR = 'od-achievement-year-export';

    public const DOCUMENT_REQUESTS = 'document-requests-export';

    public const DIRECTORY = 'exports';

    public const EXPORT_TTL_DAYS = 7;

    public const QUEUED_MESSAGE = 'Export sedang diproses di belakang layar. File akan tersedia di menu Notifikasi begitu selesai, dan Anda akan dikabari lewat WhatsApp/email.';

    /**
     * @param  array<string, mixed>  $filters  hanya untuk SCORES: from, to (Y-m-d), sections, divisi_id
     */
    public function __construct(int $userId, public string $type, public ?int $modelId = null, public array $filters = [])
    {
        parent::__construct($userId);
    }

    public function kind(): string
    {
        return $this->type;
    }

    public function uniqueId(): string
    {
        return parent::uniqueId().':'.$this->modelId.':'.md5(json_encode($this->filters));
    }

    protected function failureTitle(): string
    {
        return 'Export gagal';
    }

    protected function process(): BackgroundTaskFinished
    {
        [$status, $note] = $this->type === self::OD_ACHIEVEMENT_YEAR ? $this->pullApprovalDocument() : [BackgroundTaskFinished::STATUS_SUCCESS, ''];

        [$export, $filename, $title] = match ($this->type) {
            self::USERS => [new UserExport, 'user_export_'.date('Ymd_His').'.xlsx', 'Export user selesai'],
            self::TRAINING => $this->training(),
            self::LEARNING_MODULE => $this->learningModule(),
            self::TRAINING_QUESTIONS => $this->trainingQuestions(),
            self::LEARNING_MODULE_QUESTIONS => $this->learningModuleQuestions(),
            self::SCORES => $this->scores(),
            self::OD_WEEKLY, self::OD_ACHIEVEMENT, self::OD_ACHIEVEMENT_YEAR, self::DOCUMENT_REQUESTS => $this->odReport(),
            default => throw new InvalidArgumentException("Jenis export tidak dikenal: {$this->type}"),
        };

        $path = self::DIRECTORY.'/'.Str::uuid().'/'.$filename;
        try {
            Excel::store($export, $path, 'local');
        } finally {
            // Sheet rekap memasang pengikat nilai sendiri; pastikan kembali ke bawaan walau export gagal di tengah.
            TrainingEvaluationSheet::restoreDefaultValueBinder();
        }

        return new BackgroundTaskFinished(
            $this->kind(),
            $status,
            $title,
            trim("File {$filename} sudah siap diunduh. {$note}"),
            downloadPath: $path,
            downloadName: $filename,
        );
    }

    /**
     * @return array{0: TrainingRekapWorkbook, 1: string, 2: string}
     */
    private function training(): array
    {
        $training = Training::findOrFail($this->modelId);

        return [
            new TrainingRekapWorkbook($training, User::find($this->userId)),
            'rekap_pelatihan_'.Str::slug($training->title).'_'.date('Ymd_His').'.xlsx',
            'Export rekap pelatihan selesai',
        ];
    }

    /**
     * @return array{0: LearningModuleRekapExport, 1: string, 2: string}
     */
    private function learningModule(): array
    {
        $module = LearningModule::findOrFail($this->modelId);

        return [
            new LearningModuleRekapExport($module),
            'rekap_modul_'.Str::slug($module->title).'_'.date('Ymd_His').'.xlsx',
            'Export rekap modul selesai',
        ];
    }

    /**
     * @return array{0: TrainingQuestionsExport, 1: string, 2: string}
     */
    private function trainingQuestions(): array
    {
        $training = Training::findOrFail($this->modelId);

        return [
            new TrainingQuestionsExport($training),
            'soal_pelatihan_'.Str::slug($training->title).'_'.date('Ymd_His').'.xlsx',
            'Export soal pelatihan selesai',
        ];
    }

    /**
     * @return array{0: LearningModuleQuestionsExport, 1: string, 2: string}
     */
    private function learningModuleQuestions(): array
    {
        $module = LearningModule::findOrFail($this->modelId);

        return [
            new LearningModuleQuestionsExport($module),
            'soal_modul_'.Str::slug($module->title).'_'.date('Ymd_His').'.xlsx',
            'Export soal modul selesai',
        ];
    }

    /**
     * Achievement setahun bersumber dari sheet Approval Document yang terhubung di Pengaturan OD, jadi isi terbarunya
     * ditarik dulu ke Approval Dokumen. Hanya untuk Leader, sama seperti tombol Import. Sheet yang tidak terbaca tidak
     * menggagalkan ekspor: filenya memakai data terakhir di aplikasi, dan user diberi tahu.
     *
     * @return array{0: string, 1: string} status dan keterangan untuk notifikasi
     */
    private function pullApprovalDocument(): array
    {
        $viewer = User::findOrFail($this->userId);
        $sheet = OdSheetImport::approvalSheet();
        if (! $sheet || ! $viewer->can('Manage:OdReport')) {
            return [BackgroundTaskFinished::STATUS_SUCCESS, ''];
        }

        try {
            $result = app(OdSheetImport::class)->importApproval($sheet[0], $sheet[1], $viewer);

            return [
                BackgroundTaskFinished::STATUS_SUCCESS,
                $result['created'] + $result['updated'] === 0
                    ? 'Isinya sudah sama dengan sheet Approval Document terbaru.'
                    : "Data terbaru diambil dari sheet Approval Document: {$result['created']} dokumen baru, {$result['updated']} diperbarui.",
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                BackgroundTaskFinished::STATUS_PARTIAL,
                'Sheet Approval Document tidak bisa dibaca, jadi isinya memakai data terakhir di aplikasi. Periksa link dan aksesnya di Pengaturan OD.',
            ];
        }
    }

    /**
     * OD Report: isinya mengikuti hak akses user yang mengekspor (Staff hanya datanya sendiri) dan filter yang
     * sedang aktif di layar. filters: month (Y-m), member_id, week (Y-m-d), status, search (semuanya opsional), dan
     * year untuk Achievement setahun.
     *
     * @return array{0: OdWeeklyExport|OdAchievementExport|OdAchievementYearExport|DocumentRequestExport, 1: string, 2: string}
     */
    private function odReport(): array
    {
        $viewer = User::findOrFail($this->userId);
        $month = $this->filters['month'] ?? OdWeek::of(today())->month();
        $memberId = $this->filters['member_id'] ?? null;
        $label = OdWeek::monthLabel($month);
        $year = (string) ($this->filters['year'] ?? '');

        return match ($this->type) {
            self::OD_WEEKLY => [
                new OdWeeklyExport($viewer, $month, $memberId, $this->filters['week'] ?? null, $this->filters['status'] ?? null, $this->filters['search'] ?? null),
                "Weekly Report {$label}.xlsx",
                'Export Weekly Report selesai',
            ],
            self::OD_ACHIEVEMENT => [new OdAchievementExport($viewer, $month, $memberId), 'ACHIEVEMENT BUSDEV '.mb_strtoupper($label).'.xlsx', 'Export Achievement selesai'],
            self::OD_ACHIEVEMENT_YEAR => [new OdAchievementYearExport($viewer, $year), OdAchievementYearExport::fileName($year), "Export Achievement setahun {$year} selesai"],
            default => [new DocumentRequestExport($viewer), 'permintaan_dokumen_'.date('Ymd_His').'.xlsx', 'Export Permintaan Dokumen selesai'],
        };
    }

    /**
     * @return array{0: ScoreRecapExport, 1: string, 2: string}
     */
    private function scores(): array
    {
        $from = CarbonImmutable::parse($this->filters['from']);
        $to = CarbonImmutable::parse($this->filters['to']);

        return [
            new ScoreRecapExport($from, $to, $this->filters['sections'], $this->filters['divisi_id'] ?? null),
            'rekap_nilai_'.$from->format('Ymd').'-'.$to->format('Ymd').'_'.date('Ymd_His').'.xlsx',
            'Export rekap nilai selesai',
        ];
    }
}
