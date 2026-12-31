<?php

namespace App\Exports;

use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Achievement satu tahun dalam satu file: tab JAN sampai DES, masing-masing sama persis dengan ekspor bulanannya.
 * Bulan tanpa dokumen tetap punya tab (hanya judul kolom) supaya jelas bulannya kosong, bukan terlewat.
 */
class OdAchievementYearExport implements Export, WithMultipleSheets
{
    public function __construct(private User $viewer, private string $year, private ?int $memberId = null) {}

    /** @return list<OdAchievementExport> */
    public function sheets(): array
    {
        return array_map(
            fn (int $month) => new OdAchievementExport($this->viewer, sprintf('%s-%02d', $this->year, $month), $this->memberId),
            range(1, 12),
        );
    }
}
