@props(['filters'])

{{--
    Tombol Filter x-data-table: pilih kolom, lalu nilainya. Setiap nilai adalah tautan biasa (filter dijalankan server);
    public/data-table.js berpindah antar halaman panel dan menyaring daftar saat mengetik di kotak cari.
    `filters`: list ['key', 'label', 'icon', 'type', 'value', 'valueLabel', 'clearUrl', 'options' => [['label', 'url', 'active']]].
    Filter type date (rentang tanggal) berupa form kecil dengan dua tanggal; lihat App\Support\DataTable::filters().
--}}
@php
    $activeCount = collect($filters)->whereNotNull('value')->count();
@endphp
<div class="dt-menu">
    <button type="button" @class(['btn btn-default dt-menu-toggle', 'is-active' => $activeCount]) data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-filter" aria-hidden="true"></i> Filter
        @if ($activeCount)
            <span class="dt-menu-count">{{ $activeCount }}<span class="sr-only"> filter aktif</span></span>
        @endif
    </button>
    <div class="dropdown-menu dropdown-menu-right dt-panel" data-dt-panel="filter" role="dialog" aria-label="Filter data">
        <div class="dt-page" data-dt-page-id="fields">
            <div class="dt-panel-head">
                <span class="dt-panel-title">Filter</span>
            </div>
            <div class="dt-panel-body">
                @foreach ($filters as $filter)
                    <button type="button" @class(['dt-field', 'is-active' => $filter['value'] !== null]) data-dt-page="{{ $filter['key'] }}">
                        <i class="{{ $filter['icon'] }} dt-field-icon" aria-hidden="true"></i>
                        <span class="dt-field-label">{{ $filter['label'] }}</span>
                        @if ($filter['value'] !== null)
                            <span class="dt-field-meta" title="{{ $filter['valueLabel'] }}">{{ $filter['valueLabel'] }}</span>
                        @endif
                        <i class="fas fa-chevron-right dt-field-chevron" aria-hidden="true"></i>
                    </button>
                @endforeach
                <div class="dt-panel-divider"></div>
                <button type="button" class="dt-field" data-dt-action="search">
                    <i class="fas fa-search dt-field-icon" aria-hidden="true"></i>
                    <span class="dt-field-label">Cari di semua kolom</span>
                </button>
            </div>
        </div>

        @foreach ($filters as $filter)
            <div class="dt-page" data-dt-page-id="{{ $filter['key'] }}" hidden>
                <div class="dt-panel-head">
                    <button type="button" class="dt-panel-back" data-dt-page="fields" aria-label="Kembali ke daftar filter"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                    <span class="dt-panel-title">{{ $filter['label'] }}</span>
                </div>
                @if ($filter['type'] === 'date')
                    <form action="{{ $filter['action'] }}" method="GET" class="dt-panel-form">
                        @foreach ($filter['keep'] as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        @foreach (['from' => 'Dari tanggal', 'to' => 'Sampai tanggal'] as $side => $label)
                            <label class="dt-panel-label" for="dt-{{ $filter[$side]['name'] }}">{{ $label }}</label>
                            <input type="date" class="form-control form-control-sm" id="dt-{{ $filter[$side]['name'] }}"
                                name="{{ $filter[$side]['name'] }}" value="{{ $filter[$side]['value'] }}">
                        @endforeach
                        <div class="dt-panel-form-actions">
                            @if ($filter['value'] !== null)
                                <a href="{{ $filter['clearUrl'] }}" class="btn btn-default btn-sm">Lepas</a>
                            @endif
                            <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                        </div>
                    </form>
                @else
                    @if (count($filter['options']) > 6)
                        <div class="dt-panel-search">
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input type="search" placeholder="Cari {{ Str::lower($filter['label']) }}" aria-label="Cari {{ Str::lower($filter['label']) }}" autocomplete="off" data-dt-search>
                        </div>
                    @endif
                    <div class="dt-panel-body">
                        <a href="{{ $filter['clearUrl'] }}" @class(['dt-field', 'is-active' => $filter['value'] === null])>
                            <span class="dt-field-label">Semua</span>
                            <i class="fas fa-check dt-check" aria-hidden="true"></i>
                        </a>
                        @foreach ($filter['options'] as $option)
                            <a href="{{ $option['url'] }}" @class(['dt-field', 'is-active' => $option['active']]) data-label="{{ $option['label'] }}" data-dt-item>
                                <span class="dt-field-label" title="{{ $option['label'] }}">{{ $option['label'] }}</span>
                                <i class="fas fa-check dt-check" aria-hidden="true"></i>
                            </a>
                        @endforeach
                        @if ($filter['options'] === [])
                            <p class="dt-panel-empty">Belum ada data untuk difilter</p>
                        @else
                            <p class="dt-panel-empty" data-dt-empty hidden>Tidak ada pilihan yang cocok</p>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
