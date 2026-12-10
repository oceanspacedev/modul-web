<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;

/**
 * Dasar tabel daftar yang kolomnya diatur pengguna (komponen x-data-table, mis. Permintaan Masuk dan User). Satu kolom
 * berisi satu data, dan pengguna memilih sendiri kolom yang tampil serta urutannya (tombol Kolom atau menu di judul
 * kolom; pilihannya disimpan di browser oleh public/data-table.js), jadi isinya bisa dibaca langsung dari tabel tanpa
 * membuka detailnya.
 *
 * Pencarian (search), filter (satu parameter per filter), dan urutan (sort dan arah) berjalan di server lewat query
 * string, jadi hasilnya sama saat halaman dimuat ulang atau tautannya dibagikan. Kelas turunan menentukan kolom,
 * filter, pilihan filternya, dan cara mengambil datanya (rows()).
 *
 * Jumlah baris per halaman (per_page) juga dipilih pengguna dari bagian bawah tabel (x-data-table.footer) dan diingat
 * per tabel lewat cookie, jadi pilihan itu tetap berlaku saat halaman dibuka lagi tanpa parameternya.
 */
abstract class DataTable
{
    /** Nama tabel untuk pilihan kolom yang disimpan di browser. Hanya huruf, angka, - dan _. */
    public const KEY = '';

    public const PER_PAGE = 25;

    /** Pilihan jumlah baris per halaman. */
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    /** Kolom dan arah urutan bawaan. */
    protected const DEFAULT_SORT = '';

    protected const DEFAULT_DIRECTION = 'asc';

    /**
     * Semua kolom, berurutan seperti tampilan bawaan: kunci => [label, icon, visible, locked, sort, sortable].
     * visible: tampil sebelum pengguna mengatur kolom; locked: kolom utama yang selalu tampil paling kiri; sort: jenis
     * datanya untuk label arah urutan (SORT_TYPES, bawaan text); sortable: false bila kolomnya tidak bisa diurutkan.
     */
    protected const COLUMNS = [];

    /**
     * Filter dari tombol Filter: parameter query => [label, column (kolom yang difilternya, untuk ikonnya), type].
     * type bawaan adalah pilihan tunggal (nilainya harus ada di pilihan filter itu). type 'date' adalah rentang tanggal
     * dengan dua parameter, <parameter>_dari dan <parameter>_sampai (Y-m-d), yang masing-masing boleh kosong.
     */
    protected const FILTERS = [];

    /** Nilai sort versi lama => [kolom, arah], supaya tautan yang sudah tersimpan tetap menghasilkan urutan yang sama. */
    protected const LEGACY_SORTS = [];

    /** Parameter query lain yang ikut dipertahankan saat mencari, mis. tab yang sedang dibuka. */
    protected const KEEP = [];

    /** Label tiap arah urutan per jenis data, dan arah yang dipakai bila tautan tidak menyebut arah. */
    protected const SORT_TYPES = [
        'text' => ['asc' => 'A → Z', 'desc' => 'Z → A', 'default' => 'asc'],
        'date' => ['asc' => 'Terlama dulu', 'desc' => 'Terbaru dulu', 'default' => 'desc'],
        'number' => ['asc' => 'Terkecil dulu', 'desc' => 'Terbesar dulu', 'default' => 'desc'],
        'rank' => ['asc' => 'Tertinggi dulu', 'desc' => 'Terendah dulu', 'default' => 'asc'],
        'stage' => ['asc' => 'Tahap awal dulu', 'desc' => 'Tahap akhir dulu', 'default' => 'asc'],
    ];

    /** @var array<string, string> filter yang aktif: parameter → nilai yang valid */
    protected array $active = [];

    /** @var array<string, array{dari: ?string, sampai: ?string}> rentang tanggal yang aktif: parameter → batasnya (Y-m-d) */
    protected array $ranges = [];

    protected int $perPage;

    protected string $sort;

    protected string $direction;

    /** Kata pencarian apa adanya (tanpa spasi di ujung); kosong bila tidak mencari. */
    protected string $search;

    /**
     * @param  array<string, array<int|string, string>>  $options  pilihan tiap filter: nilai → label
     */
    public function __construct(protected Request $request, protected array $options)
    {
        // Hanya nilai yang ada di pilihannya yang dipakai, jadi tautan lama atau yang diubah tangan tidak memunculkan
        // filter yang tidak bisa dilepas dari panel.
        foreach (static::FILTERS as $param => $filter) {
            if (($filter['type'] ?? null) === 'date') {
                $range = ['dari' => $this->dateParam($param.'_dari'), 'sampai' => $this->dateParam($param.'_sampai')];
                if ($range['dari'] !== null || $range['sampai'] !== null) {
                    $this->ranges[$param] = $range;
                }

                continue;
            }

            $value = $this->param($param);
            if ($value !== null && array_key_exists($value, $options[$param] ?? [])) {
                $this->active[$param] = $value;
            }
        }

        [$sort, $direction] = static::LEGACY_SORTS[$this->param('sort') ?? ''] ?? [$this->param('sort'), $this->param('arah')];
        // Kolom yang tidak dikenal atau tidak bisa diurutkan: kembali ke urutan bawaan, arahnya ikut diabaikan.
        if ($sort !== null && ! static::isSortable($sort)) {
            $direction = null;
        }
        $this->sort = static::isSortable((string) $sort) ? $sort : static::DEFAULT_SORT;
        $this->direction = in_array($direction, ['asc', 'desc'], true) ? $direction : static::sortType($this->sort)['default'];
        $this->search = trim((string) $this->param('search'));
        $this->perPage = $this->resolvePerPage();
    }

    /**
     * Data halaman ini, sudah dicari, difilter, diurutkan, dan dibagi per halaman.
     *
     * @return LengthAwarePaginator<int, mixed>
     */
    abstract public function rows(): LengthAwarePaginator;

    /**
     * Kolom untuk tampilan: definisinya, arah urutan yang sedang dipakai (null = tidak diurutkan), dan tautan untuk
     * mengurutkan naik/turun (kosong bila kolomnya tidak bisa diurutkan).
     *
     * @return list<array{key: string, label: string, icon: string, visible: bool, locked: bool, sorted: ?string, sorts: list<array{direction: string, label: string, url: string, active: bool}>}>
     */
    public function columns(): array
    {
        return collect(static::COLUMNS)->map(fn (array $column, string $key) => [
            'key' => $key,
            'label' => $column['label'],
            'icon' => $column['icon'],
            'visible' => $column['visible'] ?? false,
            'locked' => $column['locked'] ?? false,
            'sorted' => $this->sort === $key ? $this->direction : null,
            'sorts' => static::isSortable($key) ? array_map(fn (string $direction) => [
                'direction' => $direction,
                'label' => static::sortType($key)[$direction],
                'url' => $this->sortUrl($key, $direction),
                'active' => $this->sort === $key && $this->direction === $direction,
            ], ['asc', 'desc']) : [],
        ])->values()->all();
    }

    /**
     * Filter untuk panel Filter: pilihan beserta tautannya, nilai yang aktif, dan tautan untuk melepasnya.
     *
     * Filter rentang tanggal (type date) tidak punya pilihan; isinya nama dan nilai kedua batasnya (from, to), alamat
     * form (action), dan parameter lain yang ikut dikirim (keep).
     *
     * @return list<array{key: string, label: string, icon: string, type: string, value: ?string, valueLabel: ?string, clearUrl: string, options: list<array{label: string, url: string, active: bool}>}>
     */
    public function filters(): array
    {
        return collect(static::FILTERS)->map(function (array $filter, string $param) {
            $base = ['key' => $param, 'label' => $filter['label'], 'icon' => static::COLUMNS[$filter['column']]['icon']];

            if (($filter['type'] ?? null) === 'date') {
                $range = $this->ranges[$param] ?? ['dari' => null, 'sampai' => null];
                $names = [$param.'_dari', $param.'_sampai'];

                return [
                    ...$base,
                    'type' => 'date',
                    'value' => isset($this->ranges[$param]) ? 'range' : null,
                    'valueLabel' => self::rangeLabel($range),
                    'clearUrl' => $this->url(array_fill_keys($names, null)),
                    'options' => [],
                    'action' => $this->request->url(),
                    'from' => ['name' => $names[0], 'value' => $range['dari']],
                    'to' => ['name' => $names[1], 'value' => $range['sampai']],
                    // Parameter lain ikut terkirim saat rentangnya diterapkan; halaman kembali ke yang pertama.
                    'keep' => array_filter(Arr::except($this->request->query(), [...$names, 'page']), fn ($value) => is_string($value) && $value !== ''),
                ];
            }

            $value = $this->active[$param] ?? null;

            return [
                ...$base,
                'type' => 'options',
                'value' => $value,
                'valueLabel' => $value === null ? null : $this->options[$param][$value],
                'clearUrl' => $this->url([$param => null]),
                'options' => collect($this->options[$param] ?? [])->map(fn (string $label, int|string $option) => [
                    'label' => $label,
                    'url' => $this->url([$param => (string) $option]),
                    'active' => $value === (string) $option,
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Filter dan urutan yang sedang aktif, masing-masing dengan tautan untuk melepasnya.
     *
     * @return list<array{label: string, value: string, icon: string, url: string}>
     */
    public function chips(): array
    {
        $chips = collect($this->filters())
            ->filter(fn (array $filter) => $filter['value'] !== null)
            ->map(fn (array $filter) => ['label' => $filter['label'], 'value' => $filter['valueLabel'], 'icon' => $filter['icon'], 'url' => $filter['clearUrl']])
            ->values();

        if (! $this->isDefaultSort()) {
            $chips->push([
                'label' => 'Urutan',
                'value' => static::COLUMNS[$this->sort]['label'].' · '.static::sortType($this->sort)[$this->direction],
                'icon' => 'fas fa-sort-amount-down',
                'url' => $this->url(['sort' => null, 'arah' => null]),
            ]);
        }

        return $chips->all();
    }

    /** Lepas semua filter dan kembali ke urutan bawaan; pencarian dan parameter KEEP tetap. */
    public function resetUrl(): string
    {
        return $this->url([...array_fill_keys(static::filterParams(), null), 'sort' => null, 'arah' => null]);
    }

    /**
     * Pilihan jumlah baris per halaman, masing-masing dengan tautannya.
     *
     * @return list<array{value: int, url: string, active: bool}>
     */
    public function perPageOptions(): array
    {
        return array_map(fn (int $option) => [
            'value' => $option,
            'url' => $this->url(['per_page' => (string) $option]),
            'active' => $option === $this->perPage,
        ], static::PER_PAGE_OPTIONS);
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    /**
     * Parameter yang ikut terkirim saat kotak pencarian dipakai: parameter KEEP, filter, dan urutan.
     *
     * @return array<string, string>
     */
    public function searchParams(): array
    {
        $keep = [];
        foreach (static::KEEP as $param) {
            if (($value = $this->param($param)) !== null) {
                $keep[$param] = $value;
            }
        }

        $ranges = [];
        foreach ($this->ranges as $param => $range) {
            foreach ($range as $side => $date) {
                if ($date !== null) {
                    $ranges[$param.'_'.$side] = $date;
                }
            }
        }
        // Jumlah baris hanya ikut bila sedang ada di tautan; selebihnya diingat lewat cookie.
        $perPage = $this->param('per_page') === (string) $this->perPage ? ['per_page' => (string) $this->perPage] : [];

        return [...$keep, ...$this->active, ...$ranges, ...($this->isDefaultSort() ? [] : ['sort' => $this->sort, 'arah' => $this->direction]), ...$perPage];
    }

    public function direction(): string
    {
        return $this->direction;
    }

    /** Pencarian atau filter sedang membatasi daftar (untuk pesan "tidak ada yang cocok"). */
    public function isNarrowed(): bool
    {
        return $this->search !== '' || $this->active !== [] || $this->ranges !== [];
    }

    /**
     * Bagi hasil query per halaman sesuai jumlah baris yang dipilih pengguna.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginate(Builder $query): LengthAwarePaginator
    {
        return $query->paginate($this->perPage)->withQueryString();
    }

    /**
     * Urutkan query menurut kolom atau subquery, dengan data kosong selalu di bawah apa pun arahnya. Kolom teks juga
     * menganggap teks kosong sebagai kosong.
     *
     * @param  Builder<*>  $query
     */
    protected function orderBlanksLast(Builder $query, QueryBuilder|string $expression, ?string $direction = null, ?bool $text = null): void
    {
        [$sql, $bindings] = $expression instanceof QueryBuilder
            ? ['('.$expression->toSql().')', $expression->getBindings()]
            : [$query->getQuery()->getGrammar()->wrap($expression), []];
        $text ??= static::sortTypeOf($this->sort) === 'text';
        $direction = ($direction ?? $this->direction) === 'desc' ? 'desc' : 'asc';

        $query->orderByRaw(
            $text ? "case when {$sql} is null or {$sql} = '' then 1 else 0 end" : "case when {$sql} is null then 1 else 0 end",
            $text ? [...$bindings, ...$bindings] : $bindings,
        )->orderByRaw("{$sql} {$direction}", $bindings);
    }

    /**
     * Batasi query ke rentang tanggal filter `$param` (type date) pada kolom tanggal atau waktu `$column`.
     *
     * @param  Builder<*>  $query
     */
    protected function whereInRange(Builder $query, string $param, string $column): void
    {
        $range = $this->ranges[$param] ?? null;
        if ($range === null) {
            return;
        }

        $query->when($range['dari'], fn (Builder $q, string $date) => $q->whereDate($column, '>=', $date))
            ->when($range['sampai'], fn (Builder $q, string $date) => $q->whereDate($column, '<=', $date));
    }

    /** Semua parameter query milik filter, termasuk kedua batas filter rentang tanggal. */
    protected static function filterParams(): array
    {
        $params = [];
        foreach (static::FILTERS as $param => $filter) {
            array_push($params, ...(($filter['type'] ?? null) === 'date' ? [$param.'_dari', $param.'_sampai'] : [$param]));
        }

        return $params;
    }

    /**
     * Jumlah baris per halaman: dari tautan bila ada (lalu diingat), kalau tidak dari pilihan yang diingat, kalau
     * tidak bawaan tabelnya. Nilai di luar pilihan diabaikan.
     */
    private function resolvePerPage(): int
    {
        $cookie = 'dt_per_page_'.static::KEY;
        $chosen = self::perPageChoice($this->param('per_page'));
        if ($chosen !== null) {
            Cookie::queue(Cookie::forever($cookie, (string) $chosen));

            return $chosen;
        }

        $remembered = $this->request->cookie($cookie);

        return self::perPageChoice(is_string($remembered) ? $remembered : null) ?? static::PER_PAGE;
    }

    private static function perPageChoice(?string $value): ?int
    {
        return $value !== null && ctype_digit($value) && in_array((int) $value, static::PER_PAGE_OPTIONS, true) ? (int) $value : null;
    }

    /** Parameter tanggal Y-m-d yang valid; selain itu dianggap tidak diisi. */
    private function dateParam(string $name): ?string
    {
        $value = $this->param($name);

        return $value !== null && Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? $value : null;
    }

    /** @param  array{dari: ?string, sampai: ?string}  $range */
    private static function rangeLabel(array $range): ?string
    {
        $format = fn (string $date) => Carbon::createFromFormat('Y-m-d', $date)->format('d/m/Y');

        return match (true) {
            $range['dari'] !== null && $range['sampai'] !== null => $format($range['dari']).' – '.$format($range['sampai']),
            $range['dari'] !== null => 'Sejak '.$format($range['dari']),
            $range['sampai'] !== null => 'Sampai '.$format($range['sampai']),
            default => null,
        };
    }

    protected function isDefaultSort(): bool
    {
        return $this->sort === static::DEFAULT_SORT && $this->direction === static::DEFAULT_DIRECTION;
    }

    protected function sortUrl(string $column, string $direction): string
    {
        $isDefault = $column === static::DEFAULT_SORT && $direction === static::DEFAULT_DIRECTION;

        return $this->url($isDefault ? ['sort' => null, 'arah' => null] : ['sort' => $column, 'arah' => $direction]);
    }

    /**
     * Halaman ini dengan parameter yang diubah (null = dilepas), kembali ke halaman pertama. Nilai sort versi lama ikut
     * tertimpa begitu urutan diubah.
     *
     * @param  array<string, ?string>  $changes
     */
    protected function url(array $changes): string
    {
        $query = array_filter([...$this->request->query(), ...$changes, 'page' => null], fn ($value) => $value !== null && $value !== '');

        return $this->request->url().($query === [] ? '' : '?'.Arr::query($query));
    }

    /** Parameter query berupa teks; array atau kosong dianggap tidak diisi. */
    protected function param(string $name): ?string
    {
        $value = $this->request->query($name);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /** Jenis data kolom (kunci SORT_TYPES). */
    protected static function sortTypeOf(string $column): string
    {
        return static::COLUMNS[$column]['sort'] ?? 'text';
    }

    /** @return array{asc: string, desc: string, default: string} */
    protected static function sortType(string $column): array
    {
        return static::SORT_TYPES[static::sortTypeOf($column)];
    }

    protected static function isSortable(string $column): bool
    {
        return isset(static::COLUMNS[$column]) && (static::COLUMNS[$column]['sortable'] ?? true);
    }

    /**
     * Pilihan filter dari daftar teks: tanpa yang kosong atau dobel, urutan pertama dipertahankan.
     *
     * @param  iterable<?string>  $values
     * @return array<string, string>
     */
    protected static function choices(iterable $values): array
    {
        $choices = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '' && $value !== '-') {
                $choices[$value] = $value;
            }
        }

        return $choices;
    }
}
