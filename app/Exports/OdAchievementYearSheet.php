<?php

namespace App\Exports;

use App\Exports\Concerns\WritesTextAsText;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Satu tab Ekspor Achievement Tahunan. Letak, judul, lebar, dan warna kolom sama dengan file tim "Data Dokumen Rilis",
 * jadi barisnya bisa disalin langsung ke sana: tab SOP, IK, dan Job Desk memakai daftar ungu (judul kolom di baris 2,
 * kolom PIC disembunyikan), tab SE & MEMO memakai daftar kuning dengan kolom dan istilah statusnya sendiri.
 */
class OdAchievementYearSheet implements FromArray, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithTitle
{
    use WritesTextAsText;

    /** Format tanggal pendek Excel: tampil menurut pengaturan tanggal komputer yang membuka, seperti di file tim. */
    private const SHORT_DATE = 14;

    /** @param  Collection<int, OdDocument>  $documents  dengan relasi status dan pic */
    public function __construct(private string $title, private Collection $documents, private ?OdDocumentStatus $firstOpen, private bool $isMemo) {}

    public function title(): string
    {
        return $this->title;
    }

    public function startCell(): string
    {
        return $this->isMemo ? 'A1' : 'A2';
    }

    public function array(): array
    {
        $columns = $this->columns();

        return [
            array_keys($columns),
            ...$this->documents->map(fn (OdDocument $document, int $index) => array_map(fn (array $column) => $column[1]($document, $index + 1), array_values($columns))),
        ];
    }

    /** @return array<string, array{0: float, 1: \Closure(OdDocument, int): mixed}> judul kolom → lebar dan isinya */
    private function columns(): array
    {
        $number = fn (OdDocument $d, int $number) => $number;
        $title = fn (OdDocument $d) => $d->title;
        $businessUnit = fn (OdDocument $d) => $d->badan_usaha === '-' ? null : $d->badan_usaha;
        $status = fn (OdDocument $d) => match (true) {
            $d->status->isDone() => 'Released',
            $d->status->is($this->firstOpen) => $this->isMemo ? 'Pending' : 'Approval',
            default => $d->status->name,
        };
        $submitted = fn (OdDocument $d) => Date::dateTimeToExcel($d->submitted_at);
        $received = fn (OdDocument $d) => $d->received_at ? Date::dateTimeToExcel($d->received_at) : null;
        $pic = fn (OdDocument $d) => $d->pic?->nama_lengkap;
        $note = fn (OdDocument $d) => $d->catatan;

        return $this->isMemo ? [
            'NO' => [6.43, $number],
            'Tanggal Penyerahan' => [25.57, $submitted],
            'Diserahkan Oleh' => [28, $pic],
            'Diproses Oleh' => [18.71, fn (OdDocument $d) => $d->diproses_oleh],
            'Badan Usaha' => [37, $businessUnit],
            'Nama Dokumen' => [102.86, $title],
            'Status Dokumen' => [29.43, $status],
            'Keterangan Pending' => [60.86, $note],
        ] : [
            '' => [9.14, $number],
            'Judul' => [98.86, $title],
            'Jenis' => [13.86, fn (OdDocument $d) => $d->jenis],
            'Badan Usaha' => [17, $businessUnit],
            'Status' => [17.14, $status],
            'PIC' => [18.43, $pic],
            'Tanggal Penyerahan' => [21, $submitted],
            'Tanggal Diterima' => [21.57, $received],
            'Keterangan' => [31.71, $note],
        ];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

            $columns = $this->columns();
            $lastColumn = chr(ord('A') + count($columns) - 1);
            $header = $this->isMemo ? 1 : 2;
            $lastRow = $header + $this->documents->count();

            $sheet->getStyle("A{$header}:{$lastColumn}{$lastRow}")->applyFromArray([
                'font' => ['size' => $this->isMemo ? 11 : 10],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $letter = 'A';
            foreach ($columns as $label => [$width]) {
                $sheet->getColumnDimension($letter)->setWidth($width)->setVisible($label !== 'PIC');
                $cells = $sheet->getStyle("{$letter}{$header}:{$letter}{$lastRow}");
                if (str_starts_with($label, 'Tanggal')) {
                    $cells->getNumberFormat()->setBuiltInFormatCode(self::SHORT_DATE);
                }
                if (in_array($label, ['Judul', 'Nama Dokumen', 'Keterangan Pending'], true) || ($this->isMemo && $label === 'Badan Usaha')) {
                    $cells->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                }
                // Hanya teks panjang: nama di kolom PIC yang tersembunyi tidak boleh ikut meninggikan barisnya.
                $cells->getAlignment()->setWrapText(in_array($label, ['Judul', 'Nama Dokumen', 'Keterangan', 'Keterangan Pending'], true));
                $letter++;
            }

            $sheet->getStyle("A{$header}:{$lastColumn}{$header}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $this->isMemo ? 'FFFFFF00' : 'FFD9D2E9']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->setAutoFilter("A{$header}:{$lastColumn}{$lastRow}");

            self::restoreDefaultValueBinder();
        }];
    }
}
