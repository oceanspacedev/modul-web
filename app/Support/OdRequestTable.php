<?php

namespace App\Support;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Tabel Permintaan Masuk: satu kolom satu data, kolom yang tampil dipilih pengguna (lihat DataTable). Jumlah pengajuan
 * kecil dan beberapa kolomnya dihitung dari proses (status, prioritas, progres), jadi pencarian, filter, dan urutannya
 * dijalankan pada koleksi.
 */
final class OdRequestTable extends DataTable
{
    public const KEY = 'permintaan-masuk';

    protected const DEFAULT_SORT = 'tanggal';

    protected const DEFAULT_DIRECTION = 'desc';

    protected const COLUMNS = [
        'kode' => ['label' => 'Kode', 'icon' => 'fas fa-hashtag', 'visible' => true, 'locked' => true],
        'kategori' => ['label' => 'Kategori', 'icon' => 'fas fa-folder', 'visible' => true],
        'tanggal' => ['label' => 'Tanggal masuk', 'icon' => 'fas fa-calendar-alt', 'visible' => true, 'sort' => 'date'],
        'pemohon' => ['label' => 'Pemohon', 'icon' => 'fas fa-user', 'visible' => true],
        'jabatan' => ['label' => 'Jabatan', 'icon' => 'fas fa-id-badge'],
        'divisi' => ['label' => 'Divisi', 'icon' => 'fas fa-sitemap'],
        'departemen' => ['label' => 'Departemen', 'icon' => 'fas fa-building', 'visible' => true],
        'badan_usaha' => ['label' => 'Badan usaha', 'icon' => 'fas fa-briefcase', 'visible' => true],
        'atasan' => ['label' => 'Atasan', 'icon' => 'fas fa-user-tie'],
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'fab fa-whatsapp'],
        'email' => ['label' => 'Email', 'icon' => 'fas fa-envelope'],
        'proses' => ['label' => 'Proses', 'icon' => 'fas fa-file-alt', 'visible' => true],
        'jumlah' => ['label' => 'Jumlah dokumen', 'icon' => 'fas fa-layer-group', 'sort' => 'number'],
        'prioritas' => ['label' => 'Prioritas', 'icon' => 'fas fa-flag', 'visible' => true, 'sort' => 'rank'],
        'status' => ['label' => 'Status', 'icon' => 'fas fa-dot-circle', 'visible' => true, 'sort' => 'stage'],
        'progres' => ['label' => 'Progres', 'icon' => 'fas fa-tasks', 'visible' => true, 'sort' => 'number'],
        'pic' => ['label' => 'PIC', 'icon' => 'fas fa-user-check'],
        'jadwal_observasi' => ['label' => 'Jadwal observasi', 'icon' => 'fas fa-calendar-check', 'sort' => 'date'],
        'tiket_helpdesk' => ['label' => 'Tiket helpdesk', 'icon' => 'fas fa-ticket-alt'],
        'sumber' => ['label' => 'Sumber', 'icon' => 'fas fa-sign-in-alt'],
        'catatan_admin' => ['label' => 'Catatan internal', 'icon' => 'fas fa-sticky-note'],
        'diperbarui' => ['label' => 'Diperbarui', 'icon' => 'fas fa-history', 'sort' => 'date'],
    ];

    /** Nilai Urutkan versi lama (dropdown). */
    protected const LEGACY_SORTS = [
        'new' => ['tanggal', 'desc'],
        'old' => ['tanggal', 'asc'],
        'priority' => ['prioritas', 'asc'],
        'progress' => ['progres', 'asc'],
        'name' => ['pemohon', 'asc'],
    ];

    protected const FILTERS = [
        'kategori' => ['label' => 'Kategori', 'column' => 'kategori'],
        'tahap' => ['label' => 'Status', 'column' => 'status'],
        'prioritas' => ['label' => 'Prioritas', 'column' => 'prioritas'],
        'departemen' => ['label' => 'Departemen', 'column' => 'departemen'],
        'badan_usaha' => ['label' => 'Badan usaha', 'column' => 'badan_usaha'],
        'pic' => ['label' => 'PIC', 'column' => 'pic'],
    ];

    /** Status tiket berurutan, untuk filter dan urutan kolom Status. */
    private const STAGES = [...OdDocument::REQUEST_STAGES, OdDocument::STAGE_REJECTED, OdDocument::STAGE_CANCELLED];

    /**
     * @param  Collection<int, DocumentRequest>  $requests  pengajuan yang boleh dilihat user, beserta category, processes.status, dan processes.pic
     * @param  Collection<int, DocumentCategory>  $categories
     */
    public function __construct(Request $request, private Collection $requests, Collection $categories)
    {
        parent::__construct($request, [
            'kategori' => $categories->mapWithKeys(fn (DocumentCategory $category) => [$category->getKey() => $category->label()])->all(),
            'tahap' => array_combine(self::STAGES, self::STAGES),
            'prioritas' => array_combine(OdDocument::PRIORITAS, OdDocument::PRIORITAS),
            // Departemen di luar daftar (mis. dari helpdesk) tetap bisa dipilih selama ada pengajuannya.
            'departemen' => self::choices([...DocumentRequest::DEPARTMENTS, ...$requests->pluck('departemen')->sort()]),
            'badan_usaha' => self::choices($requests->pluck('badan_usaha')->sort()->all()),
            'pic' => $requests->flatMap(fn (DocumentRequest $r) => $r->processes->pluck('pic'))->filter()->unique('id')
                ->sortBy(fn (User $user) => mb_strtolower($user->nama_lengkap))
                ->mapWithKeys(fn (User $user) => [$user->getKey() => $user->nama_lengkap])->all(),
        ]);
    }

    /** @return LengthAwarePaginator<int, DocumentRequest> */
    public function rows(): LengthAwarePaginator
    {
        $rows = $this->sorted($this->filtered());
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, [
            'path' => $this->request->url(),
            'query' => $this->request->query(),
        ]);
    }

    /** @return Collection<int, DocumentRequest> */
    private function filtered(): Collection
    {
        $active = $this->active;
        $search = mb_strtolower($this->search);

        return $this->requests
            ->when($search !== '', fn (Collection $rows) => $rows->filter(fn (DocumentRequest $r) => str_contains(mb_strtolower(implode(' ', [
                $r->code, $r->category?->code, $r->nama, $r->divisi, $r->departemen, $r->jabatan, $r->atasan, $r->email, $r->whatsapp,
                $r->badan_usaha, $r->helpdesk_ticket_number, $r->picNames(), ...$r->processes->pluck('title'),
            ])), $search)))
            ->when($active['kategori'] ?? null, fn (Collection $rows, string $id) => $rows->where('document_category_id', (int) $id))
            ->when($active['tahap'] ?? null, fn (Collection $rows, string $stage) => $rows->filter(fn (DocumentRequest $r) => $r->stage() === $stage))
            ->when($active['prioritas'] ?? null, fn (Collection $rows, string $priority) => $rows->filter(fn (DocumentRequest $r) => $r->topPriority() === $priority))
            ->when($active['departemen'] ?? null, fn (Collection $rows, string $department) => $rows->where('departemen', $department))
            ->when($active['badan_usaha'] ?? null, fn (Collection $rows, string $company) => $rows->where('badan_usaha', $company))
            ->when($active['pic'] ?? null, fn (Collection $rows, string $id) => $rows->filter(fn (DocumentRequest $r) => $r->processes->contains('pic_user_id', (int) $id)));
    }

    /**
     * Urutkan menurut kolom yang dipilih. Data kosong selalu di bawah apa pun arahnya; nilai yang sama diurutkan dari
     * pengajuan terbaru.
     *
     * @param  Collection<int, DocumentRequest>  $rows
     * @return Collection<int, DocumentRequest>
     */
    private function sorted(Collection $rows): Collection
    {
        $value = $this->sortValue($this->sort);
        $keys = $rows->mapWithKeys(fn (DocumentRequest $r) => [$r->getKey() => $value($r)])->all();
        $sign = $this->direction === 'desc' ? -1 : 1;

        return $rows->sort(function (DocumentRequest $a, DocumentRequest $b) use ($keys, $sign) {
            [$x, $y] = [$keys[$a->getKey()], $keys[$b->getKey()]];
            $empty = self::isBlank($x) <=> self::isBlank($y);
            $result = $empty !== 0 || self::isBlank($x) ? $empty
                : $sign * (is_string($x) || is_string($y) ? strnatcasecmp((string) $x, (string) $y) : $x <=> $y);

            return $result ?: $b->created_at <=> $a->created_at ?: $b->getKey() <=> $a->getKey();
        })->values();
    }

    /** @return Closure(DocumentRequest): (int|string|null) */
    private function sortValue(string $column): Closure
    {
        return match ($column) {
            'kode' => fn (DocumentRequest $r) => $r->code,
            'kategori' => fn (DocumentRequest $r) => $r->category?->code,
            'tanggal' => fn (DocumentRequest $r) => $r->created_at?->getTimestamp(),
            'pemohon' => fn (DocumentRequest $r) => $r->nama,
            'proses' => fn (DocumentRequest $r) => $r->processes->first()?->title,
            'jumlah' => fn (DocumentRequest $r) => $r->processes->count(),
            'prioritas' => fn (DocumentRequest $r) => ($rank = array_search($r->topPriority(), OdDocument::PRIORITAS, true)) === false ? null : $rank,
            'status' => fn (DocumentRequest $r) => (int) array_search($r->stage(), self::STAGES, true),
            'progres' => fn (DocumentRequest $r) => $r->progress(),
            'pic' => fn (DocumentRequest $r) => $r->picNames(),
            'jadwal_observasi' => fn (DocumentRequest $r) => $r->jadwal_observasi?->getTimestamp(),
            'tiket_helpdesk' => fn (DocumentRequest $r) => $r->helpdesk_ticket_number,
            'sumber' => fn (DocumentRequest $r) => $r->sourceLabel(),
            'diperbarui' => fn (DocumentRequest $r) => $r->updated_at?->getTimestamp(),
            // jabatan, divisi, departemen, badan_usaha, atasan, whatsapp, email, catatan_admin: isi kolomnya apa adanya.
            default => fn (DocumentRequest $r) => $r->getAttribute($column),
        };
    }

    private static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
