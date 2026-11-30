<?php

namespace App\Services\Helpdesk;

use App\Models\DocumentRequest;
use App\Models\OdDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Daftar tiket untuk helpdesk (kontrak integrasi helpdesk v1.3, GET {base}/tickets): semua Permintaan Dokumen yang
 * belum dihapus, dari sumber mana pun (form web maupun helpdesk), dibaca langsung tanpa disalin ke helpdesk. Kolomnya
 * mengikuti halaman Permintaan Masuk (OdRequestController@index): Kode, Pemohon, Proses, Prioritas, Status, Progres.
 *
 * Status tiket diturunkan dari status item-itemnya (TicketSnapshot::status), bukan kolom di database, jadi filter status
 * dan hitungan per status dihitung di PHP atas hasil pencarian q/refs (yang sudah difilter di SQL). Jumlah pengajuan
 * hanya ratusan, sama seperti halaman Permintaan Masuk yang juga memuat semuanya lalu memfilter di PHP.
 */
class TicketList
{
    public const STATUSES = [TicketSnapshot::OPEN, TicketSnapshot::IN_PROGRESS, TicketSnapshot::DONE, TicketSnapshot::CANCELLED];

    /**
     * @param  array{page?: int|string|null, per_page?: int|string|null, q?: ?string, status?: ?string, refs?: ?array<int, string>}  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public static function page(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = (int) ($filters['per_page'] ?? 25);

        $rows = self::query(trim((string) ($filters['q'] ?? '')), $filters['refs'] ?? null)->get()
            ->map(fn (DocumentRequest $request) => [
                'request' => $request,
                'status' => TicketSnapshot::status($request, $request->processes),
            ]);

        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($rows as $row) {
            $counts[$row['status']['code']]++;
        }

        $status = $filters['status'] ?? null;
        if (filled($status)) {
            $rows = $rows->filter(fn (array $row) => $row['status']['code'] === $status)->values();
        }

        $total = $rows->count();

        return [
            'data' => $rows->forPage($page, $perPage)
                ->map(fn (array $row) => self::item($row['request'], $row['status']))->values()->all(),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'counts' => $counts,
            ],
        ];
    }

    /**
     * Pengajuan yang belum dihapus, terbaru dulu, sudah difilter q/refs. Relasi yang dibutuhkan item dimuat sekaligus.
     *
     * @param  array<int, string>|null  $refs
     * @return Builder<DocumentRequest>
     */
    private static function query(string $q, ?array $refs): Builder
    {
        return DocumentRequest::query()
            ->with(['category', 'processes.status'])
            ->withMax('comments', 'created_at')
            ->when($refs !== null, fn (Builder $query) => $query->whereIn('code', array_values($refs)))
            ->when($q !== '', function (Builder $query) use ($q) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';
                $query->where(fn (Builder $w) => $w
                    ->whereRaw("LOWER(code) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(nama) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('processes', fn (Builder $p) => $p->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$like])));
            })
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Satu baris daftar. Butuh relasi category, processes.status, dan agregat comments_max_created_at.
     *
     * @param  array{code: string, label: string}|null  $status
     * @return array<string, mixed>
     */
    public static function item(DocumentRequest $request, ?array $status = null): array
    {
        $processes = $request->processes;
        $titles = $processes->pluck('title')->filter()->implode(', ');

        return [
            'ref' => $request->code,
            'url' => TicketSnapshot::url($request),
            'track_url' => TicketSnapshot::trackUrl($request),
            'title' => $titles !== '' ? $titles : (string) $request->category?->name,
            'category' => [
                'key' => $request->category?->code,
                'name' => $request->category?->name,
            ],
            'reporter' => [
                'name' => $request->nama,
                'department' => $request->departemen,
                'business_entity' => $request->badan_usaha,
            ],
            'priority' => $request->topPriority(),
            'status' => $status ?? TicketSnapshot::status($request, $processes),
            'progress' => $request->trashed() ? null : $request->progress(),
            'source' => $request->source ?: DocumentRequest::SOURCE_WEB,
            'created_at' => TicketSnapshot::time($request->created_at),
            'updated_at' => TicketSnapshot::time(self::updatedAt($request, $processes)),
        ];
    }

    /**
     * Sama dengan updated_at di TicketSnapshot: perubahan terakhir pada pengajuan, item, atau komentar.
     *
     * @param  Collection<int, OdDocument>  $processes
     */
    private static function updatedAt(DocumentRequest $request, Collection $processes): ?Carbon
    {
        return collect([$request->updated_at, $request->deleted_at, $processes->max('updated_at'), $request->getAttribute('comments_max_created_at')])
            ->filter()->map(fn ($time) => Carbon::parse($time))->max();
    }
}
