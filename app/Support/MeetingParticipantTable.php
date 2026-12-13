<?php

namespace App\Support;

use App\Models\Training;
use App\Support\Meetings\MeetingParticipantSummary;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Ringkasan per peserta di kartu Riwayat aktivitas halaman meeting: satu baris per orang di rapat (lihat
 * MeetingParticipantSummary dan MeetingHistoryTable). Ringkasannya dihitung dari seluruh kejadian rapat, jadi
 * pencarian, filter, dan urutannya dijalankan di PHP, bukan di query.
 */
final class MeetingParticipantTable extends MeetingHistoryTable
{
    public const KEY = 'peserta-meeting';

    protected const DEFAULT_SORT = 'nama';

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama di meeting', 'icon' => 'fas fa-user', 'visible' => true, 'locked' => true],
        'masuk' => ['label' => 'Masuk pertama (WIB)', 'icon' => 'fas fa-sign-in-alt', 'visible' => true, 'sort' => 'date'],
        'ketepatan' => ['label' => 'Ketepatan waktu', 'icon' => 'fas fa-stopwatch', 'visible' => true, 'sortable' => false],
        'keluar' => ['label' => 'Keluar terakhir (WIB)', 'icon' => 'fas fa-sign-out-alt', 'visible' => true, 'sort' => 'date'],
        'lama' => ['label' => 'Lama di meeting', 'icon' => 'fas fa-hourglass-half', 'visible' => true, 'sort' => 'number'],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-door-open', 'visible' => true, 'sortable' => false],
        'jumlah_keluar' => ['label' => 'Jumlah keluar', 'icon' => 'fas fa-redo', 'visible' => true, 'sort' => 'number'],
        'kamera' => ['label' => 'Kamera terakhir', 'icon' => 'fas fa-video', 'visible' => true, 'sortable' => false],
        'off_cam' => ['label' => 'Jumlah Off Cam', 'icon' => 'fas fa-video-slash', 'visible' => true, 'sort' => 'number'],
        'aktivitas' => ['label' => 'Jumlah aktivitas', 'icon' => 'fas fa-exchange-alt', 'sort' => 'number'],
    ];

    protected const FILTERS = [
        'ketepatan' => ['label' => 'Ketepatan waktu', 'column' => 'ketepatan'],
        'status' => ['label' => 'Status', 'column' => 'status'],
        'kamera_akhir' => ['label' => 'Kamera terakhir', 'column' => 'kamera'],
    ];

    /** @var list<array<string, mixed>> */
    private array $people;

    public function __construct(Request $request, Training $training, string $meetingCode)
    {
        parent::__construct($request, $training, $meetingCode, [
            'ketepatan' => ['tepat' => 'Tepat waktu', 'terlambat' => 'Terlambat'],
            'status' => ['belum_keluar' => 'Belum keluar', 'keluar' => 'Sudah keluar'],
            'kamera_akhir' => ['on' => 'On Cam', 'off' => 'Off Cam'],
        ]);

        $this->people = MeetingParticipantSummary::forMeeting($training, $meetingCode);
    }

    /** Jumlah orang di rapat ini menurut pencarian nama, sebelum filter (untuk tab Per peserta). */
    public function total(): int
    {
        return count(array_filter($this->people, $this->matchesSearch(...)));
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function rows(): LengthAwarePaginator
    {
        $status = $this->active['status'] ?? null;
        $camera = $this->active['kamera_akhir'] ?? null;
        $punctual = $this->active['ketepatan'] ?? null;
        $people = array_values(array_filter($this->people, fn (array $person) => $this->matchesSearch($person)
            && ($punctual === null || $person['on_time'] === ($punctual === 'tepat'))
            && ($status === null || $person['in_meeting'] === ($status === 'belum_keluar'))
            && ($camera === null || $person['camera_on'] === ($camera === 'on'))));

        $value = fn (array $person) => match ($this->sort) {
            'masuk' => $person['first_at']->getTimestampMs(),
            'keluar' => $person['last_leave_at']?->getTimestampMs(),
            'lama' => $person['seconds'],
            'jumlah_keluar' => $person['leaves'],
            'off_cam' => $person['off_count'],
            'aktivitas' => $person['events'],
            default => mb_strtolower($person['name']),
        };
        $sign = $this->direction === 'desc' ? -1 : 1;
        // Data kosong selalu di bawah apa pun arahnya; nama memutus urutan yang sama.
        usort($people, fn (array $a, array $b) => [$value($a) === null, 0] <=> [$value($b) === null, 0]
            ?: $sign * ($value($a) <=> $value($b))
            ?: strcasecmp($a['name'], $b['name']));

        $page = LengthAwarePaginator::resolveCurrentPage(self::PAGE_NAME);

        return (new LengthAwarePaginator(
            array_slice($people, ($page - 1) * $this->perPage, $this->perPage),
            count($people),
            $this->perPage,
            $page,
            ['pageName' => self::PAGE_NAME],
        ))
            ->withPath(route('training.meeting.show', $this->training))
            ->withQueryString()
            ->appends('meeting', $this->meetingCode)
            ->fragment(self::FRAGMENT);
    }

    /** @param  array<string, mixed>  $person */
    private function matchesSearch(array $person): bool
    {
        return $this->search === '' || Str::contains($person['name'], $this->search, ignoreCase: true);
    }
}
