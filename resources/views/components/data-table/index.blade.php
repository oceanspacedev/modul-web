@props(['name', 'columns'])

{{--
    Tabel daftar yang kolomnya diatur pengguna: satu kolom berisi satu data, dan tiap pengguna memilih kolom yang tampil
    serta urutannya lewat panel Kolom (x-data-table.column-menu) atau menu di judul kolom (x-data-table.th). Pilihannya
    disimpan di browser per tabel (`name`) oleh public/data-table.js; tanpa JavaScript tabel tampil dengan kolom bawaan.

    Semua kolom selalu dirender dan setiap th/td memakai data-col="kunci kolom". Kolom yang disembunyikan diatur oleh
    elemen style data-table-style di bawah, yang sudah diisi pilihan tersimpan sebelum tabel digambar (tanpa kedip).
    `columns`: list ['key', 'label', 'icon', 'visible', 'locked', ...] berurutan seperti tampilan bawaan; kolom locked
    (kolom utama) selalu tampil paling kiri.

    Usage:
    <x-data-table name="permintaan-masuk" :columns="$columns" class="card">
        ...toolbar dengan x-data-table.filter-menu / sort-menu / column-menu, <table class="table data-table-grid">...
    </x-data-table>
--}}
@php
    $config = array_map(fn (array $column) => [
        'key' => $column['key'],
        'label' => $column['label'],
        'visible' => $column['visible'] || $column['locked'],
        'locked' => $column['locked'],
    ], $columns);
    // Sama dengan hiddenCss() di public/data-table.js. Kunci kolom dan nama tabel hanya huruf, angka, - dan _.
    $hiddenCss = collect($config)->reject(fn (array $column) => $column['visible'])
        ->map(fn (array $column) => "[data-table={$name}] table [data-col={$column['key']}]")
        ->implode(',');
    $hiddenCss = $hiddenCss === '' ? '' : $hiddenCss.'{display:none!important}';
@endphp
<div {{ $attributes->class(['data-table']) }} data-table="{{ $name }}" data-columns="{{ json_encode($config) }}">
    <style data-table-style>{{ $hiddenCss }}</style>
    @once
        <script src="{{ asset('data-table.js') }}?v={{ filemtime(public_path('data-table.js')) }}"></script>
    @endonce
    <script>window.ModulDataTable && ModulDataTable.prepaint(document.currentScript.parentNode);</script>
    {{ $slot }}
    <script>window.ModulDataTable && ModulDataTable.arrange(document.currentScript.parentNode);</script>
</div>
