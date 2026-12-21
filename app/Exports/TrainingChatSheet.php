<?php

namespace App\Exports;

use App\Exports\Concerns\StylesRekapSheet;
use App\Exports\Concerns\WritesTextAsText;
use App\Models\Training;
use App\Models\TrainingMeetingChatMessage;
use App\Support\Meetings\MeetingProviders;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class TrainingChatSheet implements FromQuery, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use StylesRekapSheet, WritesTextAsText;

    public const TITLE = 'Chat Publik';

    private const HEADINGS = ['No', 'Platform', 'Kode Meeting', 'Waktu', 'Pengirim', 'Pesan'];

    private const WIDTHS = ['A' => 6, 'B' => 18, 'C' => 22, 'D' => 24, 'E' => 30, 'F' => 70];

    private int $number = 0;

    public function __construct(private Training $training) {}

    public function title(): string
    {
        return self::TITLE;
    }

    public function query(): Builder
    {
        return TrainingMeetingChatMessage::query()
            ->where('training_id', $this->training->id)
            ->select(['id', 'provider', 'meeting_code', 'sent_time', 'sender', 'message'])
            ->orderBy('id');
    }

    public function headings(): array
    {
        return self::HEADINGS;
    }

    /**
     * @param  TrainingMeetingChatMessage  $message
     */
    public function map($message): array
    {
        return [
            ++$this->number,
            MeetingProviders::find($message->provider)?->label() ?? $message->provider,
            $message->meeting_code,
            $message->sent_time,
            $message->sender,
            $message->message,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                self::restoreDefaultValueBinder();

                $sheet = $event->sheet->getDelegate();
                $columns = count(self::HEADINGS);
                $lastRow = $sheet->getHighestDataRow();

                self::styleHeadingRow($sheet, 1, $columns);
                self::styleDataRows($sheet, 2, $lastRow, $columns);
                self::centerColumns($sheet, [1], 2, $lastRow);

                foreach (self::WIDTHS as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getStyle('A2:F'.$lastRow)->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
                $sheet->getStyle('E2:F'.$lastRow)->getAlignment()->setWrapText(true);
                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:F'.$lastRow);
            },
        ];
    }
}
