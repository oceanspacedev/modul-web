<?php

namespace App\Exports;

use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Models\TrainingParticipant;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Jawaban form evaluasi: satu baris per peserta yang mengisi, satu kolom per pertanyaan pelatihan ini. Di rekap
 * pelatihan barisnya mengikuti urutan sheet Hasil Keseluruhan (per koordinator), dengan nomor urut sendiri karena
 * hanya yang mengisi yang tercantum. Waktu Mulai adalah saat peserta membuka form yang lalu ia kirim, dari riwayat buka
 * link portal (TrainingParticipant::evaluationStartedAt()); Waktu Submit saat jawabannya terkirim.
 * Butuh relasi evaluationQuestions, participants.evaluation, dan participants.user (divisi, position, area, roles);
 * participants.portalOpens dimuat bila belum.
 *
 * Jawaban teks diketik peserta, jadi setiap teks ditulis apa adanya sebagai teks: jawaban berawalan "=" tidak
 * menjadi rumus (yang bisa menggagalkan export atau dijalankan Excel) dan "+62..." tidak berubah menjadi angka.
 */
class TrainingEvaluationSheet implements FromArray, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const TITLE = 'Evaluasi';

    private const IDENTITY_HEADINGS = ['No', 'ID Karyawan', 'Nama Peserta', 'Jabatan', 'Posisi', 'Divisi', 'Area', 'Tanggal Pelatihan', 'Materi', 'Waktu Mulai Evaluasi', 'Waktu Submit Evaluasi'];

    /** Lebar kolom identitas; kolom pertanyaan memakai QUESTION_WIDTH dan teksnya dibungkus. */
    private const WIDTHS = [5, 15, 36, 16, 38, 22, 30, 16, 40, 18, 18];

    private const QUESTION_WIDTH = 32;

    /**
     * @param  Collection<int, TrainingParticipant>|null  $participants  peserta dalam urutan barisnya; bawaan: urutan
     *                                                                   peserta pelatihan
     */
    public function __construct(protected Training $training, protected ?Collection $participants = null)
    {
        $training->loadMissing('participants.portalOpens');
    }

    public function title(): string
    {
        return self::TITLE;
    }

    public function headings(): array
    {
        return [
            ...self::IDENTITY_HEADINGS,
            ...$this->training->evaluationQuestions->pluck('question')->all(),
            'Rata-rata Skala',
        ];
    }

    public function array(): array
    {
        $questions = $this->training->evaluationQuestions;
        $rows = [];
        $no = 1;

        foreach ($this->participants ?? $this->training->participants as $participant) {
            $evaluation = $participant->evaluation;
            if (! $evaluation) {
                continue;
            }

            $user = $participant->user;
            $rows[] = [
                $no++,
                $user->employee_id ?? '-',
                $user->nama_lengkap ?? '-',
                $user?->jabatan?->name ?? '-',
                $user?->position?->name ?? '-',
                $user?->divisi?->name ?? '-',
                $user?->area?->name ?? '-',
                $this->training->training_date->format('d-m-Y'),
                $this->training->title,
                $participant->evaluationStartedAt()?->format('d-m-Y H:i') ?? '-',
                $evaluation->submitted_at->format('d-m-Y H:i'),
                ...$questions->map(fn ($question) => $evaluation->answerTo($question) ?? '-')->all(),
                $evaluation->average($questions) ?? '-',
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
                $columns = count($this->headings());
                $lastRow = $sheet->getHighestDataRow();
                $questions = $this->training->evaluationQuestions->count();

                // Judul kolom pertanyaan bisa satu kalimat panjang: dibungkus dan tinggi barisnya mengikuti isinya.
                self::styleHeadingRow($sheet, 1, $columns, height: null);
                self::styleDataRows($sheet, 2, $lastRow, $columns);
                self::centerColumns($sheet, [1, $columns], 2, $lastRow);

                foreach (range(1, $columns) as $index) {
                    $column = Coordinate::stringFromColumnIndex($index);
                    $isQuestion = $index > count(self::IDENTITY_HEADINGS) && $index <= count(self::IDENTITY_HEADINGS) + $questions;
                    $sheet->getColumnDimension($column)->setWidth($isQuestion ? self::QUESTION_WIDTH : (self::WIDTHS[$index - 1] ?? 16));

                    if ($isQuestion && $lastRow >= 2) {
                        $sheet->getStyle($column.'2:'.$column.$lastRow)->getAlignment()->setWrapText(true);
                    }
                }

                $sheet->freezePane('D2');
                $sheet->setAutoFilter('A1:'.Coordinate::stringFromColumnIndex($columns).max($lastRow, 1));
            },
        ];
    }
}
