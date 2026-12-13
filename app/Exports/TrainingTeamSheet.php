<?php

namespace App\Exports;

use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Support\TrainingRekapSummary;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Ringkasan per tim (koordinator): berapa pesertanya yang lengkap, berapa yang punya tiap jenis kekurangan, persentase
 * yang tidak lengkap, dan rata-rata nilainya. Baris terakhir menjumlahkan seluruh peserta. Kolom kekurangan mengikuti
 * langkah yang dipakai pelatihan (TrainingRekapSummary::issueLabels()); satu peserta bisa terhitung di beberapa kolom
 * kekurangan, tetapi hanya sekali di Tidak Lengkap.
 */
class TrainingTeamSheet implements FromArray, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const TITLE = 'Ringkasan Tim';

    public const NO_COORDINATOR = 'Tanpa koordinator';

    private const PHASES = [Training::PHASE_PRETEST => 'Pretest', Training::PHASE_POSTTEST => 'Posttest'];

    public function __construct(protected TrainingRekapSummary $summary) {}

    public function title(): string
    {
        return self::TITLE;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Koordinator', 'Jumlah Peserta', 'Lengkap',
            ...array_values($this->summary->issueLabels()),
            'Tidak Lengkap', '% Tidak Lengkap',
            ...array_map(fn (string $phase) => 'Rata-rata '.self::PHASES[$phase], $this->phases()),
        ];
    }

    public function array(): array
    {
        $rows = [$this->headings()];
        foreach ($this->summary->teams() as $team) {
            $rows[] = $this->row($team['name'] ?? self::NO_COORDINATOR, $team['participants']);
        }
        $rows[] = $this->row('Total', $this->summary->participants());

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
                $totalRow = count($this->summary->teams()) + 2;

                self::styleHeadingRow($sheet, 1, $columns);
                $sheet->getRowDimension(1)->setRowHeight(42);
                self::styleDataRows($sheet, 2, $totalRow, $columns);
                self::centerColumns($sheet, range(2, $columns), 2, $totalRow);

                $percent = Coordinate::stringFromColumnIndex(array_search('% Tidak Lengkap', $headings, true) + 1);
                $sheet->getStyle($percent.'2:'.$percent.$totalRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_PERCENTAGE);

                $sheet->getStyle('A'.$totalRow.':'.$lastCol.$totalRow)->applyFromArray([
                    'font' => ['bold' => true],
                    'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF000000']]],
                ]);

                $sheet->getColumnDimension('A')->setWidth(30);
                foreach (range(2, $columns) as $index) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth(16);
                }
                $sheet->freezePane('B2');
            },
        ];
    }

    /**
     * @param  Collection<int, TrainingParticipant>  $participants
     * @return list<string|int|float>
     */
    private function row(string $label, Collection $participants): array
    {
        $total = $participants->count();
        $complete = $participants->filter(fn (TrainingParticipant $participant) => $this->summary->isComplete($participant))->count();
        $with = fn (string $issue) => $participants->filter(fn (TrainingParticipant $participant) => isset($this->summary->issues($participant)[$issue]))->count();

        return [
            $label,
            $total,
            $complete,
            ...array_map($with, array_keys($this->summary->issueLabels())),
            $total - $complete,
            $total > 0 ? round(($total - $complete) / $total, 4) : 0.0,
            ...array_map(fn (string $phase) => $this->summary->average($phase, $participants) ?? '-', $this->phases()),
        ];
    }

    /**
     * @return list<string> fase kuis yang dipakai pelatihan ini
     */
    private function phases(): array
    {
        return array_values(array_filter(array_keys(self::PHASES), fn (string $phase) => $this->summary->training->hasPhase($phase)));
    }
}
