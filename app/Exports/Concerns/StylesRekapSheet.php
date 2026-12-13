<?php

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tampilan bersama sheet rekap pelatihan: baris judul kolom berwarna, garis tipis antarsel, dan warna penanda.
 */
trait StylesRekapSheet
{
    public const HEADING_FILL = 'FFFFD966';

    /** Baris peserta yang menjadi koordinator timnya. */
    public const COORDINATOR_FILL = 'FFFFF2CC';

    /** Baris peserta yang sudah dinonaktifkan di master User. */
    public const INACTIVE_FILL = 'FFF8CBAD';

    /** Nilai di bawah rata-rata pelatihan. */
    public const LOW_SCORE_FONT = 'FFC00000';

    /**
     * @param  float|null  $height  tinggi baris; null membiarkan Excel menyesuaikannya dengan judul yang dibungkus
     */
    protected static function styleHeadingRow(Worksheet $sheet, int $row, int $columns, ?float $height = 30): void
    {
        if ($height !== null) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }
        $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex($columns).$row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADING_FILL]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFBFBFBF']]],
        ]);
    }

    protected static function styleDataRows(Worksheet $sheet, int $firstRow, int $lastRow, int $columns): void
    {
        if ($lastRow < $firstRow) {
            return;
        }

        $sheet->getStyle('A'.$firstRow.':'.Coordinate::stringFromColumnIndex($columns).$lastRow)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFD0D0D0']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    protected static function fillRow(Worksheet $sheet, int $row, int $columns, string $argb): void
    {
        $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex($columns).$row)
            ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($argb);
    }

    /**
     * Rata tengah isi kolom-kolom tertentu.
     *
     * @param  list<int>  $columnIndexes  indeks kolom, mulai dari 1
     */
    protected static function centerColumns(Worksheet $sheet, array $columnIndexes, int $firstRow, int $lastRow): void
    {
        if ($lastRow < $firstRow) {
            return;
        }

        foreach ($columnIndexes as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->getStyle($column.$firstRow.':'.$column.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
    }
}
