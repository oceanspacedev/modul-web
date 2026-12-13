<?php

namespace App\Support;

use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\TrainingWaLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Tabel peserta di halaman detail pelatihan: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat
 * DataTable). Status undangan WhatsApp tiap peserta punya kolom sendiri dan bisa dipilah lewat tab di atas tabel;
 * kolom Link portal menunjukkan apakah dan kapan peserta membuka link undangannya.
 * Kolom presensi, kamera, kuis, dan evaluasi hanya ada bila pelatihannya memakainya. Keterangan presensi punya kolom
 * sendiri supaya alasan sebuah status (catatan meeting, rekap kamera, alasan peserta) terbaca tanpa membuka rincian.
 */
final class TrainingParticipantTable extends DataTable
{
    public const KEY = 'peserta-pelatihan';

    /** Tiap peserta membawa beberapa modal, jadi halaman bawaan dibuat pendek. */
    public const PER_PAGE = 10;

    /** Bagian halaman detail yang memuat tabel ini; semua tautan tabel kembali ke sini. */
    public const FRAGMENT = 'peserta';

    public const WA_SENT = 'terkirim';

    public const WA_FAILED = 'gagal';

    public const WA_QUEUED = 'antrean';

    public const WA_NONE = 'belum';

    /** Status undangan WhatsApp, berurutan seperti tab: label dan kelas badge-nya. */
    public const WA_STATES = [
        self::WA_SENT => ['label' => 'Terkirim', 'badge' => 'badge-success'],
        self::WA_FAILED => ['label' => 'Gagal kirim', 'badge' => 'badge-danger'],
        self::WA_QUEUED => ['label' => 'Dalam antrean', 'badge' => 'badge-warning'],
        self::WA_NONE => ['label' => 'Belum dikirim', 'badge' => 'badge-secondary'],
    ];

    protected const COLUMNS = [
        'nama' => ['label' => 'Nama peserta', 'icon' => 'fas fa-user', 'visible' => true, 'locked' => true],
        'id_karyawan' => ['label' => 'ID karyawan', 'icon' => 'fas fa-id-badge', 'visible' => true],
        'divisi' => ['label' => 'Divisi', 'icon' => 'fas fa-sitemap', 'visible' => true],
        'no_hp' => ['label' => 'No. WhatsApp', 'icon' => 'fas fa-phone'],
        'email' => ['label' => 'Email', 'icon' => 'fas fa-envelope'],
        'wa' => ['label' => 'Undangan WA', 'icon' => 'fab fa-whatsapp', 'visible' => true, 'sortable' => false],
        'wa_terkirim' => ['label' => 'Terakhir terkirim', 'icon' => 'fas fa-paper-plane', 'visible' => true, 'sort' => 'date'],
        'wa_keterangan' => ['label' => 'Keterangan WA', 'icon' => 'fas fa-comment-dots', 'sortable' => false],
        'wa_percobaan' => ['label' => 'Percobaan kirim', 'icon' => 'fas fa-redo', 'sort' => 'number'],
        'link' => ['label' => 'Link portal', 'icon' => 'fas fa-link', 'visible' => true, 'sortable' => false],
        'link_pertama' => ['label' => 'Pertama dibuka', 'icon' => 'fas fa-door-open', 'visible' => true, 'sort' => 'date'],
        'link_terakhir' => ['label' => 'Terakhir dibuka', 'icon' => 'fas fa-history', 'sort' => 'date'],
        'link_jumlah' => ['label' => 'Jumlah buka', 'icon' => 'fas fa-mouse-pointer', 'sort' => 'number'],
        'presensi' => ['label' => 'Presensi', 'icon' => 'fas fa-user-check', 'visible' => true],
        'presensi_keterangan' => ['label' => 'Keterangan presensi', 'icon' => 'fas fa-comment-alt', 'visible' => true, 'sortable' => false],
        'kamera' => ['label' => 'Kamera', 'icon' => 'fas fa-video', 'visible' => true, 'sortable' => false],
        'pretest' => ['label' => 'Pretest', 'icon' => 'fas fa-pen', 'visible' => true, 'sort' => 'number'],
        'posttest' => ['label' => 'Posttest', 'icon' => 'fas fa-pen-square', 'visible' => true, 'sort' => 'number'],
        'evaluasi' => ['label' => 'Evaluasi', 'icon' => 'fas fa-star', 'visible' => true, 'sortable' => false],
    ];

    protected const FILTERS = [
        'wa' => ['label' => 'Undangan WA', 'column' => 'wa'],
        'link' => ['label' => 'Link portal', 'column' => 'link'],
        'presensi' => ['label' => 'Presensi', 'column' => 'presensi'],
        'divisi' => ['label' => 'Divisi', 'column' => 'divisi'],
        'kuis' => ['label' => 'Kuis', 'column' => 'posttest'],
        'evaluasi' => ['label' => 'Evaluasi', 'column' => 'evaluasi'],
    ];

    private const PRESENSI = ['hadir' => 'Hadir', 'tidak_hadir' => 'Tidak hadir', 'pending' => 'Belum absen'];

    /** @var list<string> kolom dan filter yang tidak dipakai pelatihan ini */
    private array $unused;

    /**
     * @param  bool  $showsCamera  ada data kamera (rekap atau pemantauan) untuk ditampilkan
     * @param  bool  $showsEvaluation  form evaluasi dipakai
     */
    public function __construct(Request $request, private Training $training, bool $showsCamera, bool $showsEvaluation)
    {
        $mainPhase = $training->mainPhase();
        $this->unused = array_keys(array_filter([
            'presensi' => ! $training->has_attendance,
            'presensi_keterangan' => ! $training->has_attendance,
            'kamera' => ! $showsCamera,
            'pretest' => ! $training->has_pretest,
            'posttest' => ! $training->has_posttest,
            'kuis' => $mainPhase === null,
            'evaluasi' => ! $showsEvaluation,
        ]));

        parent::__construct($request, array_diff_key([
            'wa' => array_map(fn (array $state) => $state['label'], self::WA_STATES),
            'link' => ['sudah' => 'Sudah dibuka', 'belum' => 'Belum dibuka'],
            'presensi' => [...self::PRESENSI, 'pending' => $training->attendancePendingLabel(), ...($training->attendanceFromMeeting() ? [] : ['review' => 'Perlu dicek'])],
            'divisi' => DB::table('divisis')
                ->whereIn('id', DB::table('users')->select('divisi_id')
                    ->whereIn('id', $training->participants()->toBase()->select('user_id')))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'kuis' => ['sudah' => 'Sudah dikerjakan', 'belum' => 'Belum dikerjakan'],
            'evaluasi' => ['sudah' => 'Sudah diisi', 'belum' => 'Belum diisi'],
        ], array_flip($this->unused)));
    }

    /** @return LengthAwarePaginator<int, TrainingParticipant> */
    public function rows(): LengthAwarePaginator
    {
        $query = $this->filtered()
            ->with([
                'user.divisi', 'quizResult', 'pretestResult', 'evaluation',
                // Pengingat tiap 15 menit bisa menumpuk riwayat gagal, jadi hanya yang terbaru yang dimuat.
                'waLogs' => fn ($logs) => $logs->limit(TrainingParticipant::WA_LOGS_SHOWN),
                'waLogs.sender:id,nama_lengkap',
                'portalOpens' => fn ($opens) => $opens->limit(TrainingParticipant::PORTAL_OPENS_SHOWN),
            ])
            ->withWaSummary();
        $this->orderRows($query);

        return $this->paginate($query)->onEachSide(1)->fragment(self::FRAGMENT);
    }

    public function columns(): array
    {
        return array_values(array_filter(
            array_map(fn (array $column) => [...$column, 'label' => $this->label($column['key'])], parent::columns()),
            fn (array $column) => ! in_array($column['key'], $this->unused, true),
        ));
    }

    public function filters(): array
    {
        return array_values(array_filter(parent::filters(), fn (array $filter) => ! in_array($filter['key'], $this->unused, true)));
    }

    public function chips(): array
    {
        $generic = self::COLUMNS['posttest']['label'].' · ';

        return array_map(fn (array $chip) => str_starts_with($chip['value'], $generic)
            ? [...$chip, 'value' => $this->label('posttest').' · '.substr($chip['value'], strlen($generic))]
            : $chip, parent::chips());
    }

    /**
     * Jumlah peserta per status undangan WhatsApp menurut pencarian dan filter lain (tanpa filter Undangan WA), untuk
     * tab di atas tabel.
     *
     * @return array<string, int>
     */
    public function waCounts(): array
    {
        return self::countWa($this->filtered(withWa: false));
    }

    /**
     * Jumlah seluruh peserta pelatihan per status undangan WhatsApp, tanpa pencarian dan filter, untuk ringkasan di
     * atas halaman detail.
     *
     * @return array<string, int>
     */
    public static function waTotals(Training $training): array
    {
        return self::countWa(TrainingParticipant::query()->where('training_participants.training_id', $training->getKey()));
    }

    /**
     * @param  Builder<TrainingParticipant>  $query
     * @return array<string, int>
     */
    private static function countWa(Builder $query): array
    {
        $row = $query->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when '.self::waSql(self::WA_FAILED).' then 1 else 0 end) as gagal')
            ->selectRaw('sum(case when '.self::waSql(self::WA_QUEUED).' then 1 else 0 end) as antrean')
            ->selectRaw('sum(case when '.self::waSql(self::WA_SENT).' then 1 else 0 end) as terkirim')
            ->first();
        $counts = array_map(intval(...), ['total' => $row->total, 'gagal' => $row->gagal, 'antrean' => $row->antrean, 'terkirim' => $row->terkirim]);

        return [...$counts, self::WA_NONE => $counts['total'] - $counts['gagal'] - $counts['antrean'] - $counts['terkirim']];
    }

    /** Tautan tab status undangan: null untuk Semua. Filter lain dan urutan tetap. */
    public function waUrl(?string $state): string
    {
        return $this->url(['wa' => $state]);
    }

    public function activeWa(): ?string
    {
        return $this->active['wa'] ?? null;
    }

    /** Halaman detail tanpa pencarian, filter, dan urutan. */
    public function clearUrl(): string
    {
        return $this->request->url().'#'.self::FRAGMENT;
    }

    /** Status undangan seorang peserta (kunci WA_STATES). Status terakhir didahulukan, sama seperti waState(). */
    public static function waStateOf(TrainingParticipant $participant): string
    {
        return match (true) {
            $participant->waFailed() => self::WA_FAILED,
            $participant->wa_status === 'Dalam antrean' => self::WA_QUEUED,
            $participant->wa_sent_at !== null => self::WA_SENT,
            default => self::WA_NONE,
        };
    }

    protected function url(array $changes): string
    {
        return parent::url($changes).'#'.self::FRAGMENT;
    }

    /** Label kolom untuk pelatihan ini: kuis tunggal tanpa pretest disebut "Kuis". */
    private function label(string $column): string
    {
        return $column === 'posttest' && ! $this->training->has_pretest ? 'Kuis' : self::COLUMNS[$column]['label'];
    }

    /** @return Builder<TrainingParticipant> */
    private function filtered(bool $withWa = true): Builder
    {
        $active = $this->active;
        $search = '%'.$this->search.'%';
        $phase = $this->training->mainPhase();

        return TrainingParticipant::query()
            ->where('training_participants.training_id', $this->training->getKey())
            ->when($this->search !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user
                ->where('nama_lengkap', 'like', $search)
                ->orWhere('employee_id', 'like', $search)
                ->orWhere('no_hp', 'like', $search)
                ->orWhere('email', 'like', $search)
                ->orWhereHas('divisi', fn (Builder $divisi) => $divisi->where('name', 'like', $search))))
            ->when($withWa ? ($active['wa'] ?? null) : null, fn (Builder $query, string $state) => $query->whereRaw(self::waSql($state)))
            ->when($active['link'] ?? null, fn (Builder $query, string $opened) => $query->{$opened === 'sudah' ? 'whereNotNull' : 'whereNull'}('training_participants.portal_first_opened_at'))
            ->when($active['presensi'] ?? null, fn (Builder $query, string $status) => $query->whereRaw(TrainingParticipant::attendanceSql($this->training).' = ?', [$status]))
            ->when($active['divisi'] ?? null, fn (Builder $query, string $id) => $query->whereHas('user', fn (Builder $user) => $user->where('divisi_id', (int) $id)))
            ->when($active['kuis'] ?? null, fn (Builder $query, string $done) => $query->{$done === 'sudah' ? 'whereExists' : 'whereNotExists'}($this->results($phase)))
            ->when($active['evaluasi'] ?? null, fn (Builder $query, string $done) => $query->{$done === 'sudah' ? 'whereHas' : 'whereDoesntHave'}('evaluation'));
    }

    /**
     * Urutkan menurut kolom yang dipilih; tanpa pilihan, urutan saat peserta ditambahkan. Data kosong selalu di bawah.
     *
     * @param  Builder<TrainingParticipant>  $query
     */
    private function orderRows(Builder $query): void
    {
        $user = fn (string $column) => DB::table('users')->select($column)->whereColumn('users.id', 'training_participants.user_id');

        $expression = match ($this->sort) {
            'nama' => $user('nama_lengkap'),
            'id_karyawan' => $user('employee_id'),
            'no_hp' => $user('no_hp'),
            'email' => $user('email'),
            'divisi' => DB::table('divisis')->select('divisis.name')
                ->join('users', 'users.divisi_id', '=', 'divisis.id')
                ->whereColumn('users.id', 'training_participants.user_id'),
            'wa_terkirim' => 'training_participants.wa_sent_at',
            'wa_percobaan' => DB::table('training_wa_logs')->selectRaw('count(*)')
                ->whereColumn('training_wa_logs.training_participant_id', 'training_participants.id')
                ->where('channel', TrainingWaLog::CHANNEL_AUTO),
            'link_pertama' => 'training_participants.portal_first_opened_at',
            'link_terakhir' => 'training_participants.portal_last_opened_at',
            'link_jumlah' => 'training_participants.portal_open_count',

            'pretest' => $this->results(Training::PHASE_PRETEST)->selectRaw('max(score)'),
            'posttest' => $this->results(Training::PHASE_POSTTEST)->selectRaw('max(score)'),
            default => null,
        };

        if ($this->sort === 'presensi') {
            $query->orderByRaw(TrainingParticipant::attendanceSql($this->training).' '.$this->direction);
        } elseif ($expression !== null) {
            $this->orderBlanksLast($query, $expression);
        }
        $query->orderBy('training_participants.id');
    }

    /** Hasil kuis peserta pada satu fase, sebagai subquery per baris peserta. */
    private function results(?string $phase): \Illuminate\Database\Query\Builder
    {
        return DB::table('training_quiz_results')
            ->whereColumn('training_quiz_results.training_participant_id', 'training_participants.id')
            ->where('training_quiz_results.phase', $phase);
    }

    /** Syarat SQL satu status undangan; urutannya sama dengan waStateOf(). */
    private static function waSql(string $state): string
    {
        $failed = implode(' or ', array_map(fn (string $prefix) => "training_participants.wa_status like '{$prefix}%'", TrainingParticipant::WA_FAILED_PREFIXES));
        $queued = "training_participants.wa_status = 'Dalam antrean'";
        // wa_status kosong tidak boleh membuat "not (...)" bernilai null.
        $neither = "not (coalesce(({$failed}), 0) = 1 or coalesce(({$queued}), 0) = 1)";

        return match ($state) {
            self::WA_FAILED => "({$failed})",
            self::WA_QUEUED => "({$queued})",
            self::WA_SENT => "({$neither} and training_participants.wa_sent_at is not null)",
            default => "({$neither} and training_participants.wa_sent_at is null)",
        };
    }
}
