<?php

namespace App\Support;

use App\Enums\TrainingStatus;
use App\Models\Divisi;
use App\Models\Training;
use App\Models\User;
use App\Support\Meetings\MeetingProviders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tabel Jadwal Pelatihan: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Pencarian, filter,
 * dan urutan dijalankan di database.
 */
final class TrainingTable extends DataTable
{
    public const KEY = 'pelatihan';

    /** Nilai filter Tautan sesi untuk pelatihan tanpa tautan (tatap muka). */
    public const FACE_TO_FACE = 'tatap_muka';

    protected const DEFAULT_SORT = 'tanggal';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'topik' => ['label' => 'Topik pelatihan', 'icon' => 'fas fa-chalkboard-teacher', 'visible' => true, 'locked' => true],
        'deskripsi' => ['label' => 'Deskripsi', 'icon' => 'fas fa-align-left'],
        'pemateri' => ['label' => 'Pemateri', 'icon' => 'fas fa-user-tie', 'visible' => true],
        'divisi_pemateri' => ['label' => 'Divisi pemateri', 'icon' => 'fas fa-sitemap'],
        'tanggal' => ['label' => 'Tanggal', 'icon' => 'fas fa-calendar-alt', 'visible' => true, 'sort' => 'date'],
        'waktu' => ['label' => 'Waktu', 'icon' => 'fas fa-clock', 'visible' => true, 'sortable' => false],
        'platform' => ['label' => 'Pelaksanaan', 'icon' => 'fas fa-video', 'visible' => true],
        'tautan' => ['label' => 'Tautan sesi', 'icon' => 'fas fa-link', 'visible' => true, 'sortable' => false],
        'peserta' => ['label' => 'Peserta', 'icon' => 'fas fa-users', 'visible' => true, 'sort' => 'number'],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true, 'sort' => 'stage'],
        'dibuat' => ['label' => 'Dibuat', 'icon' => 'fas fa-calendar-plus', 'sort' => 'date'],
    ];

    protected const FILTERS = [
        'status' => ['label' => 'Status', 'column' => 'status'],
        'pemateri' => ['label' => 'Pemateri', 'column' => 'pemateri'],
        'platform' => ['label' => 'Pelaksanaan', 'column' => 'platform'],
        'tanggal' => ['label' => 'Tanggal', 'column' => 'tanggal', 'type' => 'date'],
    ];

    /**
     * @param  Builder<Training>  $trainings  pelatihan yang boleh dilihat, sudah memuat relasi tampilannya
     * @param  Collection<int, User>  $trainers  pemateri dari pelatihan yang boleh dilihat
     */
    public function __construct(Request $request, private Builder $trainings, Collection $trainers)
    {
        parent::__construct($request, [
            'status' => collect(TrainingStatus::cases())->mapWithKeys(fn (TrainingStatus $status) => [$status->value => $status->label()])->all(),
            'pemateri' => $trainers->pluck('nama_lengkap', 'id')->all(),
            'platform' => [self::FACE_TO_FACE => 'Tatap muka', ...MeetingProviders::labels()],
        ]);
    }

    /** @return LengthAwarePaginator<int, Training> */
    public function rows(): LengthAwarePaginator
    {
        $query = $this->filtered();
        $this->orderRows($query);

        return $this->paginate($query);
    }

    /**
     * Jumlah pelatihan per status menurut pencarian dan filter lain (tanpa filter Status), untuk tab di atas tabel.
     *
     * @return Collection<string, int>
     */
    public function statusCounts(): Collection
    {
        // select() mengganti kolom bawaan query (trainings.* dan hitungan peserta), yang tidak boleh ikut di GROUP BY.
        return $this->filtered(withStatus: false)->toBase()
            ->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    /** Tautan tab status: null untuk Semua. Filter lain dan urutan tetap. */
    public function statusUrl(?string $status): string
    {
        return $this->url(['status' => $status]);
    }

    public function activeStatus(): ?string
    {
        return $this->active['status'] ?? null;
    }

    /** @return Builder<Training> */
    private function filtered(bool $withStatus = true): Builder
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';

        $query = $this->trainings->clone()
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('trainings.title', 'like', $search)
                ->orWhere('trainings.description', 'like', $search)
                ->orWhereHas('trainer', fn (Builder $trainer) => $trainer->where('nama_lengkap', 'like', $search))))
            ->when($withStatus ? ($active['status'] ?? null) : null, fn (Builder $query, string $status) => $query->where('trainings.status', $status))
            ->when($active['pemateri'] ?? null, fn (Builder $query, string $id) => $query->where('trainings.trainer_id', (int) $id))
            ->when($active['platform'] ?? null, fn (Builder $query, string $platform) => $platform === self::FACE_TO_FACE
                ? $query->where(fn (Builder $none) => $none->whereNull('trainings.meeting_link')->orWhere('trainings.meeting_link', ''))
                : $query->where('trainings.meeting_platform', $platform)->whereNotNull('trainings.meeting_link')->where('trainings.meeting_link', '!=', ''));

        $this->whereInRange($query, 'tanggal', 'trainings.training_date');

        return $query;
    }

    /**
     * Urutkan menurut kolom yang dipilih. Data kosong selalu di bawah; nilai yang sama diurutkan dari jadwal terbaru.
     *
     * @param  Builder<Training>  $query
     */
    private function orderRows(Builder $query): void
    {
        match ($this->sort) {
            // Hasil withCount: tidak pernah kosong, dan aliasnya tidak bisa dipakai di dalam ekspresi.
            'peserta' => $query->orderBy('participants_count', $this->direction),
            'status' => $query->orderByRaw(self::statusOrderSql().' '.$this->direction, array_column(TrainingStatus::cases(), 'value')),
            'tanggal' => $query->orderBy('trainings.training_date', $this->direction)->orderBy('trainings.start_time', $this->direction),
            default => $this->orderBlanksLast($query, match ($this->sort) {
                'deskripsi' => 'trainings.description',
                'pemateri' => DB::table('users as trainers')->select('trainers.nama_lengkap')->whereColumn('trainers.id', 'trainings.trainer_id'),
                'divisi_pemateri' => Divisi::query()->select('divisis.name')
                    ->join('users as trainers', 'trainers.divisi_id', '=', 'divisis.id')
                    ->whereColumn('trainers.id', 'trainings.trainer_id')->toBase(),
                'platform' => 'trainings.meeting_platform',
                'dibuat' => 'trainings.created_at',
                default => 'trainings.title',
            }),
        };

        $query->orderByDesc('trainings.training_date')->orderByDesc('trainings.id');
    }

    /** Urutan status mengikuti perjalanan pelatihan: dijadwalkan, berlangsung, selesai, dibatalkan. */
    private static function statusOrderSql(): string
    {
        $cases = collect(TrainingStatus::cases())->keys()->map(fn (int $rank) => "when ? then {$rank}")->implode(' ');

        return "case trainings.status {$cases} else 99 end";
    }
}
