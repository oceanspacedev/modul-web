<?php

namespace App\Support;

use App\Models\Training;
use App\Models\TrainingMeetingEvent;
use App\Models\TrainingMeetingMonitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Daftar kejadian sebuah rapat di kartu Riwayat aktivitas halaman meeting: satu kolom satu data (lihat
 * MeetingHistoryTable). Jenis aktivitas dipilah lewat tab di atas tabel, dan status kamera punya kolom serta
 * filternya sendiri.
 */
final class MeetingActivityTable extends MeetingHistoryTable
{
    public const KEY = 'aktivitas-meeting';

    public const PER_PAGE = 50;

    /** Jenis aktivitas, berurutan seperti tab: label dan tipe kejadian (TrainingMeetingEvent::TYPES) di dalamnya. */
    public const KINDS = [
        'masuk' => ['label' => 'Masuk', 'types' => ['join', 'present']],
        'keluar' => ['label' => 'Keluar', 'types' => ['leave']],
        'kamera' => ['label' => 'Kamera', 'types' => ['camera']],
    ];

    protected const DEFAULT_SORT = 'waktu';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'waktu' => ['label' => 'Waktu (WIB)', 'icon' => 'fas fa-clock', 'visible' => true, 'locked' => true, 'sort' => 'date'],
        'nama' => ['label' => 'Nama di meeting', 'icon' => 'fas fa-user', 'visible' => true],
        'aktivitas' => ['label' => 'Aktivitas', 'icon' => 'fas fa-exchange-alt', 'visible' => true, 'sortable' => false],
        'kamera' => ['label' => 'Kamera', 'icon' => 'fas fa-video', 'visible' => true, 'sortable' => false],
    ];

    protected const FILTERS = [
        'jenis' => ['label' => 'Aktivitas', 'column' => 'aktivitas'],
        'kamera' => ['label' => 'Kamera', 'column' => 'kamera'],
    ];

    public function __construct(Request $request, Training $training, string $meetingCode)
    {
        parent::__construct($request, $training, $meetingCode, [
            'jenis' => array_map(fn (array $kind) => $kind['label'], self::KINDS),
            'kamera' => ['on' => 'On Cam', 'off' => 'Off Cam'],
        ]);
    }

    /** @return LengthAwarePaginator<int, TrainingMeetingEvent> */
    public function rows(): LengthAwarePaginator
    {
        $query = $this->filtered();
        if (isset($this->active['jenis'])) {
            $query->whereIn('type', self::KINDS[$this->active['jenis']]['types']);
        }
        if ($this->sort === 'nama') {
            $query->orderBy('name', $this->direction)->orderBy('observed_at')->orderBy('id');
        } else {
            $query->orderBy('observed_at', $this->direction)->orderBy('id', $this->direction);
        }

        return $query->paginate($this->perPage, pageName: self::PAGE_NAME)
            ->withPath(route('training.meeting.show', $this->training))
            ->withQueryString()
            ->appends('meeting', $this->meetingCode)
            ->fragment(self::FRAGMENT);
    }

    /**
     * Tab jenis aktivitas beserta jumlahnya menurut pencarian dan filter kamera yang sedang dipakai. `$current` false
     * bila yang sedang tampil ringkasan per peserta: tidak ada tab yang aktif dan tautannya kembali ke daftar ini.
     *
     * @return list<array{key: string, label: string, url: string, active: bool, count: int}>
     */
    public function tabs(bool $current = true): array
    {
        $counts = $this->filtered()->toBase()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');
        $active = $current ? ($this->active['jenis'] ?? null) : false;
        $url = fn (?string $kind) => $current ? $this->url(['jenis' => $kind]) : $this->viewUrl(null, ['jenis' => $kind]);

        return [
            ['key' => 'semua', 'label' => 'Semua', 'url' => $url(null), 'active' => $active === null, 'count' => (int) $counts->sum()],
            ...collect(self::KINDS)->map(fn (array $kind, string $key) => [
                'key' => $key,
                'label' => $kind['label'],
                'url' => $url($key),
                'active' => $active === $key,
                'count' => (int) $counts->only($kind['types'])->sum(),
            ])->values()->all(),
        ];
    }

    /** Kejadian rapat ini menurut pencarian nama dan filter kamera; jenis aktivitas dipilah pemanggilnya. */
    private function filtered(): Builder
    {
        $monitors = TrainingMeetingMonitor::query()
            ->where('training_id', $this->training->id)
            ->where('meeting_code', $this->meetingCode)
            ->select('id');

        return TrainingMeetingEvent::query()
            ->whereIn('monitor_id', $monitors)
            // Nama dicari apa adanya: % dan _ pada kata kunci bukan wildcard.
            ->when($this->search !== '', fn (Builder $query) => $query->whereRaw(
                "name like ? escape '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $this->search).'%'],
            ))
            ->when(isset($this->active['kamera']), fn (Builder $query) => $query->where('camera_on', $this->active['kamera'] === 'on'));
    }
}
