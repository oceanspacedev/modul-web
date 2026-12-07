<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

/**
 * Dasar tabel daftar yang kolomnya diatur pengguna (komponen x-data-table, mis. Permintaan Masuk dan User). Satu kolom
 * berisi satu data, dan pengguna memilih sendiri kolom yang tampil serta urutannya (tombol Kolom atau menu di judul
 * kolom; pilihannya disimpan di browser oleh public/data-table.js), jadi isinya bisa dibaca langsung dari tabel tanpa
 * membuka detailnya.
 *
 * Pencarian (search), filter (satu parameter per filter), dan urutan (sort dan arah) berjalan di server lewat query
 * string, jadi hasilnya sama saat halaman dimuat ulang atau tautannya dibagikan. Kelas turunan menentukan kolom,
 * filter, pilihan filternya, dan cara mengambil datanya (rows()).
 */
abstract class DataTable
{
    /** Nama tabel untuk pilihan kolom yang disimpan di browser. Hanya huruf, angka, - dan _. */
    public const KEY = '';

    public const PER_PAGE = 25;

    /** Kolom dan arah urutan bawaan. */
    protected const DEFAULT_SORT = '';

    protected const DEFAULT_DIRECTION = 'asc';

    /**
     * Semua kolom, berurutan seperti tampilan bawaan: kunci => [label, icon, visible, locked, sort, sortable].
     * visible: tampil sebelum pengguna mengatur kolom; locked: kolom utama yang selalu tampil paling kiri; sort: jenis
     * datanya untuk label arah urutan (SORT_TYPES, bawaan text); sortable: false bila kolomnya tidak bisa diurutkan.
     */
    protected const COLUMNS = [];

    /** Filter dari tombol Filter: parameter query => [label, column (kolom yang difilternya, untuk ikonnya)]. */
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
        foreach (array_keys(static::FILTERS) as $param) {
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
     * @return list<array{key: string, label: string, icon: string, value: ?string, valueLabel: ?string, clearUrl: string, options: list<array{label: string, url: string, active: bool}>}>
     */
    public function filters(): array
    {
        return collect(static::FILTERS)->map(function (array $filter, string $param) {
            $value = $this->active[$param] ?? null;

            return [
                'key' => $param,
                'label' => $filter['label'],
                'icon' => static::COLUMNS[$filter['column']]['icon'],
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
        return $this->url([...array_fill_keys(array_keys(static::FILTERS), null), 'sort' => null, 'arah' => null]);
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

        return [...$keep, ...$this->active, ...($this->isDefaultSort() ? [] : ['sort' => $this->sort, 'arah' => $this->direction])];
    }

    public function direction(): string
    {
        return $this->direction;
    }

    /** Pencarian atau filter sedang membatasi daftar (untuk pesan "tidak ada yang cocok"). */
    public function isNarrowed(): bool
    {
        return $this->search !== '' || $this->active !== [];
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
