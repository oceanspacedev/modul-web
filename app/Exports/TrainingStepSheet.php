<?php

namespace App\Exports;

use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Support\TrainingRekapSummary;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * Sheet rincian satu langkah peserta di rekap pelatihan: presensi, pretest, atau posttest. Satu baris per peserta
 * dengan kolom rinci langkah itu (lihat TrainingStepColumns): waktu dan bukti presensi atau dasar presensi dari
 * catatan meeting, status dan nilai kuis, aktivitas, sampai waktu mulai dan waktu submit. Urutan dan nomor pesertanya
 * sama dengan sheet Hasil Keseluruhan. Jawaban form evaluasi punya sheet sendiri (TrainingEvaluationSheet).
 *
 * Butuh relasi participants.user.divisi, hasil kuis peserta, questions, attendanceFields, dan participants.portalOpens
 * (dimuat bila belum).
 */
class TrainingStepSheet implements FromArray, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const HEADING_ROW = 1;

    public const DATA_START = 2;

    public const BASE_HEADINGS = ['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'No WhatsApp'];

    public const TITLES = [
        Training::STEP_ATTENDANCE => 'Presensi',
        Training::STEP_PRETEST => 'Hasil Pretest',
        Training::STEP_POSTTEST => 'Hasil Posttest',
    ];

    /** Lebar kolom menurut judulnya; judul lain memakai DEFAULT_WIDTH. */
    private const WIDTHS = [
        'Keterangan Pretest' => 52, 'Keterangan Posttest' => 52, 'Status Pengiriman Pretest' => 26, 'Status Pengiriman Posttest' => 26,
        'No' => 5, 'ID Karyawan' => 15, 'Nama Peserta' => 36, 'Divisi' => 22, 'No WhatsApp' => 16,
        'Status Kehadiran' => 32, 'Waktu Absen' => 18, 'Bukti Screenshot' => 18, 'Foto Kehadiran' => 18,
        'Jam Masuk Meeting' => 18, 'Ketepatan Waktu' => 20, 'Lama di Meeting (menit)' => 14, 'Kamera' => 44, 'Nama di Meeting' => 28,
    ];

    private const DEFAULT_WIDTH = 18;

    public function __construct(protected TrainingRekapSummary $summary, protected string $step)
    {
        if (! isset(self::TITLES[$step])) {
            throw new InvalidArgumentException("Langkah [{$step}] tidak punya sheet rincian.");
        }

        $summary->training->loadMissing(['participants.user.divisi', 'participants.portalOpens', 'questions', 'attendanceFields']);
    }

    public function title(): string
    {
        return self::TITLES[$this->step];
    }

    public function step(): string
    {
        return $this->step;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            ...self::BASE_HEADINGS,
            ...TrainingStepColumns::headings($this->step, detailed: true, essay: $this->hasEssay(), training: $this->summary->training),
        ];
    }

    public function array(): array
    {
        $training = $this->summary->training;
        $essay = $this->hasEssay();
        $rows = [$this->headings()];

        foreach ($this->summary->participants() as $index => $participant) {
            $user = $participant->user;

            $rows[] = [
                $index + 1,
                $user->employee_id ?? '-',
                $user->nama_lengkap ?? '-',
                $user?->divisi?->name ?? '-',
                $user->no_hp ?? '-',
                ...TrainingStepColumns::cells($this->step, $training, $participant, detailed: true, essay: $essay),
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                self::restoreDefaultValueBinder();

                $sheet = $event->sheet->getDelegate();
                $headings = $this->headings();
                $columns = count($headings);
                $dStart = self::DATA_START;
                $lastRow = self::HEADING_ROW + $this->summary->participants()->count();

                self::styleHeadingRow($sheet, self::HEADING_ROW, $columns);
                self::styleDataRows($sheet, $dStart, $lastRow, $columns);
                self::centerColumns($sheet, array_keys(array_filter(
                    array_combine(range(1, $columns), $headings),
                    fn (string $heading) => in_array($heading, ['No', 'Status Kehadiran'], true) || str_starts_with($heading, 'Nilai '),
                )), $dStart, $lastRow);

                // Bukti presensi dan kolom foto form presensi: tautan pendek yang bisa diklik, bukan URL panjang.
                $photoHeadings = $this->step === Training::STEP_ATTENDANCE ? TrainingStepColumns::photoHeadings($this->summary->training) : [];
                foreach ($headings as $position => $heading) {
                    $col = Coordinate::stringFromColumnIndex($position + 1);
                    $sheet->getColumnDimension($col)->setWidth(self::WIDTHS[$heading] ?? (str_starts_with($heading, 'Catatan Essay') ? 28 : self::DEFAULT_WIDTH));

                    if ($lastRow < $dStart || ! in_array($heading, $photoHeadings, true)) {
                        continue;
                    }

                    $sheet->getStyle($col.$dStart.':'.$col.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    for ($row = $dStart; $row <= $lastRow; $row++) {
                        $cell = $sheet->getCell($col.$row);
                        $url = (string) $cell->getValue();

                        if (preg_match('#^https?://#', $url) === 1) {
                            $cell->setValue('Lihat bukti');
                            $cell->getHyperlink()->setUrl($url);
                            $cell->getStyle()->getFont()->setUnderline(true)->getColor()->setARGB('FF0563C1');
                        }
                    }
                }

                $sheet->freezePane('D'.$dStart);
                $sheet->setAutoFilter('A'.self::HEADING_ROW.':'.Coordinate::stringFromColumnIndex($columns).max($lastRow, self::HEADING_ROW));
            },
        ];
    }

    private function hasEssay(): bool
    {
        return TrainingStepColumns::hasEssay($this->summary->training, $this->step);
    }
}
