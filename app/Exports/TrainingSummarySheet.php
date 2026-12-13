<?php

namespace App\Exports;

use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Support\TrainingRekapSummary;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * Sheet pertama rekap pelatihan: satu baris ringkas per peserta (identitas, koordinator, kehadiran, nilai, dan
 * keterangan kekurangannya), dikelompokkan per koordinator. Rincian tiap langkah ada di sheet masing-masing
 * (TrainingStepSheet, TrainingEvaluationSheet), jadi di sini hanya yang perlu dibaca sekilas.
 *
 * Kolom kehadiran dan nilai hanya ada bila pelatihannya memakai langkah itu. Nilai yang belum ada ditulis "-", bukan 0.
 * Butuh relasi participants.user (divisi, position) dan trainer.
 */
class TrainingSummarySheet implements FromArray, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const TITLE = 'Hasil Keseluruhan';

    public const NOTE_HEADING = 'Keterangan';

    private const IDENTITY_HEADINGS = ['No', 'ID Karyawan', 'Nama Peserta', 'Divisi', 'Posisi', 'Koordinator'];

    private const PHASES = [Training::PHASE_PRETEST => 'Pretest', Training::PHASE_POSTTEST => 'Posttest'];

    private const WIDTHS = [
        'No' => 5, 'ID Karyawan' => 15, 'Nama Peserta' => 36, 'Divisi' => 22, 'Posisi' => 38, 'Koordinator' => 32,
        'Kehadiran' => 14, 'Status Kamera' => 30, self::NOTE_HEADING => 50,
    ];

    private const DEFAULT_WIDTH = 16;

    /** Baris informasi di bawah judul sheet. */
    private const INFO_ROWS = 4;

    public function __construct(protected TrainingRekapSummary $summary)
    {
        $summary->training->loadMissing(['trainer', 'participants.user.divisi', 'participants.user.position']);
    }

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        $training = $this->summary->training;

        return [
            ...self::IDENTITY_HEADINGS,
            ...($training->has_attendance ? ['Kehadiran'] : []),
            ...($this->hasCameraColumn() ? ['Status Kamera'] : []),
            ...array_map(fn (string $phase) => self::scoreHeading($phase), $this->phases()),
            ...($training->attendanceFromMeeting() && $training->hasEvaluationForm() ? ['Evaluasi'] : []),
            self::NOTE_HEADING,
        ];
    }

    /** Baris judul kolom: setelah judul sheet, baris informasi, dan satu baris kosong. */
    public function headingRow(): int
    {
        return self::INFO_ROWS + 3;
    }

    public function array(): array
    {
        $training = $this->summary->training;
        $rows = [['HASIL KESELURUHAN PELATIHAN']];

        foreach ($this->trainingInfo() as [$label, $value]) {
            $rows[] = [$label, null, $value];
        }
        $rows[] = [null];
        $rows[] = $this->headings();

        foreach ($this->summary->participants() as $index => $participant) {
            $user = $participant->user;

            $rows[] = [
                $index + 1,
                $user->employee_id ?? '-',
                $user->nama_lengkap ?? '-',
                $user?->divisi?->name ?? '-',
                $user?->position?->name ?? '-',
                $this->summary->coordinatorName($participant) ?? '-',
                ...($training->has_attendance ? [$participant->attendanceLabel($training)] : []),
                ...($this->hasCameraColumn() ? [$participant->reportCameraLabel($training) ?? '-'] : []),
                ...array_map(fn (string $phase) => ($result = $participant->resultFor($phase)) ? (float) $result->score : '-', $this->phases()),
                ...($training->attendanceFromMeeting() && $training->hasEvaluationForm() ? [$participant->evaluation ? 'Sudah diisi' : 'Belum diisi'] : []),
                $this->note($participant),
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
                $lastCol = Coordinate::stringFromColumnIndex($columns);
                $hRow = $this->headingRow();
                $dStart = $hRow + 1;
                $participants = $this->summary->participants();
                $lastRow = $hRow + $participants->count();

                $sheet->mergeCells('A1:'.$lastCol.'1');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 13],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                for ($row = 2; $row <= $hRow - 2; $row++) {
                    $sheet->mergeCells("A{$row}:B{$row}");
                    $sheet->getStyle("A{$row}")->getFont()->setBold(true);
                }

                self::styleHeadingRow($sheet, $hRow, $columns);
                self::styleDataRows($sheet, $dStart, $lastRow, $columns);

                $index = array_flip($headings);
                $scoreColumns = array_map(fn (string $phase) => $index[self::scoreHeading($phase)] + 1, $this->phases());
                self::centerColumns($sheet, [
                    $index['No'] + 1,
                    ...(isset($index['Kehadiran']) ? [$index['Kehadiran'] + 1] : []),
                    ...$scoreColumns,
                ], $dStart, $lastRow);

                // Teks keterangan bisa panjang: dibungkus supaya terbaca tanpa melebarkan kolom.
                if ($lastRow >= $dStart) {
                    $col = Coordinate::stringFromColumnIndex($index[self::NOTE_HEADING] + 1);
                    $sheet->getStyle($col.$dStart.':'.$col.$lastRow)->getAlignment()->setWrapText(true);
                }

                $averages = array_map(fn (string $phase) => $this->summary->average($phase), $this->phases());
                foreach ($participants as $offset => $participant) {
                    $row = $dStart + $offset;

                    if ($participant->user?->trashed()) {
                        self::fillRow($sheet, $row, $columns, self::INACTIVE_FILL);
                    } elseif ($this->summary->isCoordinator($participant)) {
                        self::fillRow($sheet, $row, $columns, self::COORDINATOR_FILL);
                    }

                    foreach ($this->phases() as $position => $phase) {
                        $score = $participant->resultFor($phase)?->score;
                        if ($score !== null && $averages[$position] !== null && (float) $score < $averages[$position]) {
                            $sheet->getStyle(Coordinate::stringFromColumnIndex($scoreColumns[$position]).$row)
                                ->getFont()->setBold(true)->getColor()->setARGB(self::LOW_SCORE_FONT);
                        }
                    }
                }

                foreach ($headings as $position => $heading) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($position + 1))->setWidth(self::WIDTHS[$heading] ?? self::DEFAULT_WIDTH);
                }

                // Judul kolom dan nama peserta tetap terlihat saat digulir, dan tiap kolom bisa disaring.
                $sheet->freezePane('D'.$dStart);
                $sheet->setAutoFilter('A'.$hRow.':'.$lastCol.max($lastRow, $hRow));
            },
        ];
    }

    public static function scoreHeading(string $phase): string
    {
        return 'Nilai '.self::PHASES[$phase].' (0-100)';
    }

    private function note(TrainingParticipant $participant): string
    {
        $issues = $this->summary->issues($participant);
        unset($issues[TrainingRekapSummary::ABSENT], $issues[TrainingRekapSummary::NO_ATTENDANCE]);
        $training = $this->summary->training;
        $status = $training->has_attendance ? $participant->attendanceLabel($training) : null;
        $notes = $participant->user?->trashed() ? ['Karyawan nonaktif'] : [];
        if ($training->has_attendance && ! $participant->attendanceNoteIsReplaceable()) {
            $notes[] = $participant->attendance_notes;
        }
        if ($status !== null && $status !== 'Hadir') {
            if ($status === 'Perlu dicek') {
                $notes[] = $participant->attendanceConflict();
            }

            return $notes === [] ? '-' : implode(' - ', $notes);
        }
        if ($this->summary->training->attendanceFromMeeting()) {
            // Nilai, evaluasi, dan kehadiran sudah punya kolom sendiri.
            $issues = array_intersect_key($issues, array_flip([TrainingRekapSummary::LATE, TrainingRekapSummary::CAMERA]));
        }
        // Urutan tetap: keterlambatan, kamera, lalu langkah yang belum selesai.
        $camera = $participant->reportCameraLabel($training) ?? $issues[TrainingRekapSummary::CAMERA] ?? null;
        if ($this->hasCameraColumn()) {
            $camera = null;
        }
        $late = $issues[TrainingRekapSummary::LATE] ?? null;
        unset($issues[TrainingRekapSummary::LATE], $issues[TrainingRekapSummary::CAMERA]);
        $notes = [
            ...$notes,
            ...($late !== null ? [$late] : []),
            ...($camera !== null ? [$camera] : []),
            ...array_values($issues),
        ];

        return $notes === [] ? '-' : implode(' - ', $notes);
    }

    /**
     * @return list<string> fase kuis yang dipakai pelatihan ini
     */
    private function phases(): array
    {
        $training = $this->summary->training;

        return array_values(array_filter(array_keys(self::PHASES), fn (string $phase) => $training->hasPhase($phase)));
    }

    /**
     * Rekap kamera biasanya terbaca di sheet Presensi. Pelatihan daring tanpa presensi tidak punya sheet itu, jadi
     * rekap kameranya mendapat kolom di sini.
     */
    private function hasCameraColumn(): bool
    {
        $training = $this->summary->training;

        return ! $training->has_attendance && $training->isOnline();
    }

    /**
     * Informasi pelatihan. Selalu INFO_ROWS baris.
     *
     * @return list<array{string, string}>
     */
    private function trainingInfo(): array
    {
        $training = $this->summary->training;

        return [
            ['Topik Pelatihan', (string) $training->title],
            ['Pemateri', $training->trainer->nama_lengkap ?? '-'],
            ['Tanggal', $training->training_date->format('d-m-Y')],
            ['Waktu', substr((string) $training->start_time, 0, 5).' - '.substr((string) $training->end_time, 0, 5).' WIB'],
        ];
    }
}
