@props(['columns', 'direction'])

{{--
    Tombol Urutkan x-data-table: pilih arah (naik/turun), lalu kolomnya. Setiap kolom adalah tautan biasa (urutan
    dijalankan server); public/data-table.js hanya menukar tautan dan labelnya saat arah diganti.
--}}
<div class="dt-menu">
    <button type="button" class="btn btn-default dt-menu-toggle" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-sort-amount-down" aria-hidden="true"></i> Urutkan
    </button>
    <div class="dropdown-menu dropdown-menu-right dt-panel" data-dt-panel="sort" data-dt-sections role="dialog" aria-label="Urutkan data">
        <div class="dt-panel-head">
            <span class="dt-panel-title">Urutkan</span>
        </div>
        <div class="dt-panel-segment" role="group" aria-label="Arah urutan">
            @foreach (['asc' => ['Naik', 'fa-arrow-up'], 'desc' => ['Turun', 'fa-arrow-down']] as $value => [$label, $icon])
                <button type="button" @class(['active' => $direction === $value]) data-dt-direction="{{ $value }}" aria-pressed="{{ $direction === $value ? 'true' : 'false' }}">
                    <i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                </button>
            @endforeach
        </div>
        <div class="dt-panel-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" placeholder="Cari kolom" aria-label="Cari kolom" autocomplete="off" data-dt-search>
        </div>
        <div class="dt-panel-body">
            @foreach (['visible' => 'Kolom yang tampil', 'hidden' => 'Kolom tersembunyi'] as $section => $title)
                <div class="dt-section" data-dt-section="{{ $section }}">
                    <div class="dt-section-title">{{ $title }}</div>
                    <div data-dt-list>
                        @foreach ($columns as $column)
                            @continue($column['sorts'] === [] || ($column['visible'] || $column['locked']) !== ($section === 'visible'))
                            @php($sorts = collect($column['sorts'])->keyBy('direction'))
                            <a href="{{ $sorts[$direction]['url'] }}" @class(['dt-field', 'is-active' => $sorts[$direction]['active']])
                                data-field="{{ $column['key'] }}" data-label="{{ $column['label'] }}" data-dt-item draggable="false"
                                data-url-asc="{{ $sorts['asc']['url'] }}" data-url-desc="{{ $sorts['desc']['url'] }}"
                                @if ($sorts['asc']['active']) data-active-asc @endif @if ($sorts['desc']['active']) data-active-desc @endif>
                                <i class="{{ $column['icon'] }} dt-field-icon" aria-hidden="true"></i>
                                <span class="dt-field-label">{{ $column['label'] }}</span>
                                <span class="dt-field-meta" data-label-asc="{{ $sorts['asc']['label'] }}" data-label-desc="{{ $sorts['desc']['label'] }}">{{ $sorts[$direction]['label'] }}</span>
                                <i class="fas fa-check dt-check" aria-hidden="true"></i>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <p class="dt-panel-empty" data-dt-empty hidden>Tidak ada kolom yang cocok</p>
        </div>
    </div>
</div>
