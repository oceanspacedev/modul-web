@props(['columns'])

{{--
    Tombol Kolom x-data-table: daftar kolom yang ditampilkan (seret untuk mengubah urutan, ikon mata untuk
    menyembunyikan) dan yang disembunyikan (klik untuk menampilkan). Isinya disusun ulang public/data-table.js sesuai
    pilihan tersimpan; dari server tampil sesuai kolom bawaan.
--}}
@php
    $shownCount = collect($columns)->filter(fn (array $column) => $column['visible'] || $column['locked'])->count();
@endphp
<div class="dt-menu">
    <button type="button" class="btn btn-default dt-menu-toggle" data-toggle="dropdown" data-display="static" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-columns" aria-hidden="true"></i> Kolom <span class="dt-menu-count" data-dt-count>{{ $shownCount }}</span>
    </button>
    <div class="dropdown-menu dropdown-menu-right dt-panel" data-dt-panel="columns" data-dt-sections role="dialog" aria-label="Atur kolom tabel">
        <div class="dt-panel-head">
            <span class="dt-panel-title">Kolom tabel</span>
            <span class="dt-panel-meta" data-dt-summary>{{ $shownCount }} dari {{ count($columns) }} tampil</span>
        </div>
        <div class="dt-panel-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" placeholder="Cari kolom" aria-label="Cari kolom" autocomplete="off" data-dt-search>
        </div>
        <div class="dt-panel-body">
            @foreach (['visible' => 'Ditampilkan', 'hidden' => 'Disembunyikan'] as $section => $title)
                <div class="dt-section" data-dt-section="{{ $section }}">
                    <div class="dt-section-title">{{ $title }}</div>
                    <ul class="dt-fields" data-dt-list>
                        @foreach ($columns as $column)
                            @php($shown = $column['visible'] || $column['locked'])
                            @continue($shown !== ($section === 'visible'))
                            <li @class(['dt-field', 'is-hidden' => ! $shown]) data-field="{{ $column['key'] }}" data-label="{{ $column['label'] }}" data-dt-item
                                @unless ($column['locked']) data-dt-draggable @if ($shown) draggable="true" @endif @endunless>
                                <span class="dt-field-handle" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>
                                <i class="{{ $column['icon'] }} dt-field-icon" aria-hidden="true"></i>
                                <span class="dt-field-label">{{ $column['label'] }}</span>
                                @if ($column['locked'])
                                    <span class="dt-field-lock" title="Kolom utama selalu tampil"><i class="fas fa-lock" aria-hidden="true"></i><span class="sr-only">Selalu tampil</span></span>
                                @else
                                    <button type="button" class="dt-field-toggle" data-dt-action="toggle" data-dt-key="{{ $column['key'] }}"
                                        title="{{ $shown ? 'Sembunyikan' : 'Tampilkan' }}" aria-label="{{ $shown ? 'Sembunyikan' : 'Tampilkan' }} kolom {{ $column['label'] }}">
                                        <i class="fas {{ $shown ? 'fa-eye' : 'fa-eye-slash' }}" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <p class="dt-panel-empty" data-dt-empty hidden>Tidak ada kolom yang cocok</p>
        </div>
        <div class="dt-panel-foot">
            <button type="button" class="dt-panel-link" data-dt-action="reset"><i class="fas fa-undo" aria-hidden="true"></i> Kembalikan kolom bawaan</button>
        </div>
    </div>
</div>
