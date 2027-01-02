<?php

namespace App\Exports;

use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Achievement satu tahun dari Approval Dokumen, mengikuti file tim "Data Dokumen Rilis": satu tab per jenis dokumen
 * berisi semua dokumen yang diserahkan tahun itu, yang terlama dulu. Dokumen batal tidak disertakan. Tab tanpa
 * dokumen tetap ada (hanya judul kolom) supaya jelas kosong, bukan terlewat.
 */
class OdAchievementYearExport implements Export, WithMultipleSheets
{
    private const MEMO_TAB = 'Data SE & MEMO';

    /** Nama tab, sesuai urutan di file tim, dan jenis isinya. Tab SE & MEMO menampung semua jenis selain itu. */
    private const TABS = ['Data SOP' => 'SOP', self::MEMO_TAB => null, 'Data IK' => 'IK', 'Data Job Desk' => 'JD'];

    public function __construct(private User $viewer, private string $year) {}

    public static function fileName(string $year): string
    {
        return "Data Dokumen Rilis {$year} (SOP, SE, MI, IK dan JD).xlsx";
    }

    /** Masuk tab SE & MEMO, satu-satunya tab yang mencatat Diproses Oleh. */
    public static function isMemo(string $jenis): bool
    {
        return ! in_array(mb_strtoupper($jenis), self::TABS, true);
    }

    /** @return list<OdAchievementYearSheet> */
    public function sheets(): array
    {
        $documents = OdDocument::query()->manual()->visibleTo($this->viewer)
            ->whereYear('submitted_at', $this->year)
            ->whereHas('status', fn ($q) => $q->where('type', '!=', OdDocumentStatus::TYPE_CANCEL))
            ->with(['status', 'pic'])
            ->orderBy('submitted_at')->orderBy('id')
            ->get();
        $firstOpen = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN);

        return collect(self::TABS)->map(fn (?string $jenis, string $tab) => new OdAchievementYearSheet(
            $tab,
            $documents->filter(fn (OdDocument $d) => $jenis ? mb_strtoupper($d->jenis) === $jenis : self::isMemo($d->jenis))->values(),
            $firstOpen,
            isMemo: $jenis === null,
        ))->values()->all();
    }
}
