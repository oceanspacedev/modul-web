<?php

namespace Tests\Support;

use App\Exports\TrainingRekapWorkbook;
use App\Exports\TrainingStepSheet;
use App\Exports\TrainingSummarySheet;
use App\Models\Training;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Membaca rekap pelatihan (TrainingRekapWorkbook) di test tanpa bergantung pada sheet mana sebuah kolom berada.
 */
trait ReadsTrainingRekap
{
    /**
     * Sheet rekap pelatihan, per judul sheet, dalam urutan workbook.
     *
     * @return array<string, WithTitle>
     */
    protected function rekapSheets(Training $training): array
    {
        return collect((new TrainingRekapWorkbook($training))->sheets())
            ->mapWithKeys(fn (WithTitle $sheet) => [$sheet->title() => $sheet])
            ->all();
    }

    /**
     * Baris tiap peserta dari sheet rincian langkah (Presensi, Hasil Pretest, Hasil Posttest) digabung menjadi satu:
     * kolom identitas, lalu kolom tiap langkah dalam urutan sheetnya. Dikunci dengan nama peserta, tiap baris
     * dipetakan ke judul kolomnya.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rekapDetailRows(Training $training): array
    {
        $rows = [];
        foreach ($this->rekapSheets($training) as $sheet) {
            if (! $sheet instanceof TrainingStepSheet) {
                continue;
            }

            $data = $sheet->array();
            $headings = $data[TrainingStepSheet::HEADING_ROW - 1];
            foreach (array_slice($data, TrainingStepSheet::DATA_START - 1) as $row) {
                $rows[$row[2]] = ($rows[$row[2]] ?? []) + array_combine($headings, $row);
            }
        }

        return $rows;
    }

    /**
     * Baris tiap peserta di sheet Hasil Keseluruhan, dalam urutan sheetnya, dikunci dengan nama peserta.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rekapSummaryRows(Training $training): array
    {
        /** @var TrainingSummarySheet $sheet */
        $sheet = $this->rekapSheets($training)[TrainingSummarySheet::TITLE];
        $data = $sheet->array();
        $headings = $data[$sheet->headingRow() - 1];

        $rows = [];
        foreach (array_slice($data, $sheet->headingRow()) as $row) {
            $rows[$row[2]] = array_combine($headings, $row);
        }

        return $rows;
    }

    /**
     * Baris judul kolom di sheet rekap yang dibaca kembali: baris pertama yang kolom A-nya "No".
     */
    protected function rekapHeadingRow(Worksheet $sheet): int
    {
        foreach (range(1, 40) as $row) {
            if ($sheet->getCell('A'.$row)->getValue() === 'No') {
                return $row;
            }
        }

        $this->fail('Sheet "'.$sheet->getTitle().'" tidak punya baris judul kolom.');
    }

    /**
     * Rekap pelatihan sebagai file .xlsx yang dibaca kembali, untuk memeriksa tipe sel, tautan, dan tampilan.
     */
    protected function rekapSpreadsheet(Training $training): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'rekap').'.xlsx';
        file_put_contents($path, Excel::raw(new TrainingRekapWorkbook($training), ExcelFormat::XLSX));

        try {
            return IOFactory::load($path);
        } finally {
            @unlink($path);
            @unlink(substr($path, 0, -5));
        }
    }
}
