<?php

namespace App\Support;

use App\Models\Training;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Dasar tabel di kartu Riwayat aktivitas halaman meeting pelatihan: daftar kejadian (MeetingActivityTable) dan
 * ringkasan per peserta (MeetingParticipantTable), dipilih lewat parameter `tampilan`.
 *
 * Kartu itu menumpang di halaman yang juga memuat chat, dan isinya dimuat ulang lewat rute training.meeting.activity
 * selama monitoring berjalan. Karena itu semua tautannya menuju halaman meeting (bukan alamat permintaan saat ini),
 * nomor halamannya memakai parameter `aktivitas`, dan kata pencariannya parameter `nama`.
 */
abstract class MeetingHistoryTable extends DataTable
{
    /** Bagian halaman meeting yang memuat tabel ini; semua tautan tabel kembali ke sini. */
    public const FRAGMENT = 'meeting-log';

    public const PAGE_NAME = 'aktivitas';

    public const SEARCH_NAME = 'nama';

    public const VIEW_NAME = 'tampilan';

    /** Nilai `tampilan` untuk ringkasan per peserta; tanpa parameter itu yang tampil daftar kejadian. */
    public const VIEW_PARTICIPANTS = 'peserta';

    /** Parameter milik satu tampilan saja, dilepas saat berpindah tampilan. Pencarian nama tetap. */
    private const VIEW_PARAMS = ['jenis', 'kamera', 'ketepatan', 'status', 'kamera_akhir', 'sort', 'arah'];

    protected const KEEP = [self::VIEW_NAME];

    /**
     * @param  array<string, array<int|string, string>>  $options
     */
    public function __construct(Request $request, protected Training $training, protected string $meetingCode, array $options)
    {
        parent::__construct($request, $options);

        $this->search = $request->string(self::SEARCH_NAME, strict: true)->trim()->limit(120, '')->toString();
    }

    public function search(): string
    {
        return $this->search;
    }

    /** Tampilan ini tanpa pencarian (filter dan urutan tetap). */
    public function clearSearchUrl(): string
    {
        return $this->url([self::SEARCH_NAME => null]);
    }

    /** Daftar kejadian yang hanya memuat nama ini, untuk membaca perjalanan satu peserta. */
    public function nameUrl(string $name): string
    {
        return $this->viewUrl(null, [self::SEARCH_NAME => $name]);
    }

    /**
     * Pindah ke tampilan lain (null = daftar kejadian) tanpa filter dan urutan tampilan yang sekarang.
     *
     * @param  array<string, ?string>  $changes
     */
    public function viewUrl(?string $view, array $changes = []): string
    {
        return $this->url([...array_fill_keys(self::VIEW_PARAMS, null), self::VIEW_NAME => $view, ...$changes]);
    }

    /** Alamat rute training.meeting.activity dengan keadaan tabel yang sama, untuk memuat ulang isinya. */
    public function refreshUrl(): string
    {
        return route('training.meeting.activity', [
            $this->training,
            ...Arr::except($this->request->query(), ['meeting']),
            'meeting' => $this->meetingCode,
        ]);
    }

    /** Tautan tabel selalu menuju halaman meeting dan kembali ke halaman pertama riwayat; halaman chat tetap. */
    protected function url(array $changes): string
    {
        $query = array_filter(
            [...$this->request->query(), 'meeting' => $this->meetingCode, ...$changes, self::PAGE_NAME => null],
            fn ($value) => $value !== null && $value !== '',
        );

        return route('training.meeting.show', $this->training).'?'.Arr::query($query).'#'.self::FRAGMENT;
    }
}
