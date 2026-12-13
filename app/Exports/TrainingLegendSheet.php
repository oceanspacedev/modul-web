<?php

namespace App\Exports;

use App\Enums\CameraStatus;
use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Support\TrainingRekapSummary;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Sheet terakhir rekap pelatihan: arti warna di sheet Hasil Keseluruhan dan penjelasan istilah yang dipakai rekap
 * (koordinator, keterangan, lengkap, status kamera), supaya rekapnya bisa dibaca tanpa bertanya ke pembuatnya.
 */
class TrainingLegendSheet implements FromArray, WithCustomValueBinder, WithEvents, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const TITLE = 'Keterangan';

    /** Baris pertama penanda warna; urutannya sama dengan colors(). */
    private const FIRST_COLOR_ROW = 2;

    /**
     * @param  list<string>  $detailTitles  judul sheet rincian yang ada di workbook ini, berurutan
     */
    public function __construct(protected TrainingRekapSummary $summary, protected array $detailTitles = []) {}

    public function title(): string
    {
        return self::TITLE;
    }

    public function array(): array
    {
        return [
            ['Warna', 'Arti'],
            ...array_map(fn (array $color) => [$color['sample'], $color['meaning']], $this->colors()),
            [null],
            ['Istilah', 'Penjelasan'],
            ...$this->terms(),
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                self::restoreDefaultValueBinder();

                $sheet = $event->sheet->getDelegate();
                $colors = $this->colors();
                $termsHeading = self::FIRST_COLOR_ROW + count($colors) + 1;
                $lastRow = $termsHeading + count($this->terms());

                self::styleDataRows($sheet, self::FIRST_COLOR_ROW, $termsHeading - 2, 2);
                self::styleDataRows($sheet, $termsHeading + 1, $lastRow, 2);
                // Penjelasan bisa beberapa baris: dibungkus, dengan istilahnya sejajar baris pertamanya. Judul kolom
                // diberi gaya sesudahnya supaya tetap di tengah.
                $sheet->getStyle('A1:B'.$lastRow)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                self::styleHeadingRow($sheet, 1, 2);
                self::styleHeadingRow($sheet, $termsHeading, 2);

                foreach ($colors as $offset => $color) {
                    $cell = $sheet->getStyle('A'.(self::FIRST_COLOR_ROW + $offset));
                    $cell->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    if (isset($color['fill'])) {
                        $cell->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($color['fill']);
                    }
                    if (isset($color['font'])) {
                        $cell->getFont()->setBold(true)->getColor()->setARGB($color['font']);
                    }
                }

                $sheet->getStyle('A'.($termsHeading + 1).':A'.$lastRow)->getFont()->setBold(true);
                $sheet->getColumnDimension('A')->setWidth(26);
                $sheet->getColumnDimension('B')->setWidth(110);
            },
        ];
    }

    /**
     * Penanda warna di sheet Hasil Keseluruhan.
     *
     * @return list<array{sample: string|null, meaning: string, fill?: string, font?: string}>
     */
    private function colors(): array
    {
        $training = $this->summary->training;
        $averages = [];
        foreach ([Training::PHASE_PRETEST => 'Pretest', Training::PHASE_POSTTEST => 'Posttest'] as $phase => $label) {
            $average = $training->hasPhase($phase) ? $this->summary->average($phase) : null;
            if ($average !== null) {
                $averages[] = $label.' '.rtrim(rtrim(number_format($average, 1, '.', ''), '0'), '.');
            }
        }

        return [
            ['sample' => null, 'meaning' => 'Koordinator tim: peserta yang membawahi peserta lain di pelatihan ini.', 'fill' => self::COORDINATOR_FILL],
            ...($training->hasQuiz() ? [[
                'sample' => 'Angka merah',
                'meaning' => 'Nilai di bawah rata-rata pelatihan'.($averages === [] ? '.' : ' ('.implode(', ', $averages).').'),
                'font' => self::LOW_SCORE_FONT,
            ]] : []),
            ['sample' => null, 'meaning' => 'Karyawan yang sudah dinonaktifkan di master User.', 'fill' => self::INACTIVE_FILL],
        ];
    }

    /**
     * @return list<array{string, string}>
     */
    private function terms(): array
    {
        $training = $this->summary->training;

        return [
            ['Koordinator', 'Atasan tertinggi peserta menurut approval line di master User yang juga menjadi peserta pelatihan ini. Peserta yang membawahi peserta lain menjadi koordinator timnya sendiri; selain itu yang ditulis atasan langsungnya. Tanda "-" berarti atasannya belum diisi di master User.'],
            [TrainingSummarySheet::NOTE_HEADING, 'Kekurangan peserta di pelatihan ini: '.mb_strtolower(implode(', ', array_values($this->summary->issueLabels()))).'. Tanda "-" berarti tidak ada kekurangan.'],
            ['Lengkap / Tidak Lengkap', 'Lengkap berarti peserta tidak punya kekurangan di kolom '.TrainingSummarySheet::NOTE_HEADING.'. Di sheet '.TrainingTeamSheet::TITLE.', satu peserta bisa terhitung di beberapa kolom kekurangan tetapi hanya sekali di Tidak Lengkap, dan persentasenya dihitung dari jumlah peserta timnya.'],
            ...($training->hasQuiz() ? [['Nilai', 'Skala 0-100. Tanda "-" berarti belum mengerjakan; 0 berarti mengerjakan dan salah semua.']] : []),
            ...($training->isOnline() ? [
                [CameraStatus::OnCam->label(), 'Kamera menyala di lebih dari separuh pengecekan.'],
                [CameraStatus::Partial->label(), 'Kamera pernah menyala, tetapi hanya separuh pengecekan atau kurang.'],
                [CameraStatus::OffCam->label(), 'Kamera tidak pernah terlihat menyala.'],
            ] : []),
            ...($this->detailTitles === [] ? [] : [['Rincian', 'Sheet '.collect($this->detailTitles)->join(', ', ' dan ').' berisi rincian tiap langkah.']]),
        ];
    }
}
