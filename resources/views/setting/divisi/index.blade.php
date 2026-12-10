@extends('layout.main_template')

{{-- Daftar Divisi: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\DivisiTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Divisi" subtitle="Divisi per area, kepala divisi, dan jumlah karyawannya." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addDivisi">
                        <i class="fas fa-plus"></i> Tambah Divisi
                    </button>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash :with-errors="false" />

            {{-- Pencarian, filter, urutan, dan pembagian halaman dijalankan server (App\Support\DivisiTable). --}}
            <x-data-table :name="App\Support\DivisiTable::KEY" :columns="$columns" class="card">
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('divisi.index') }}" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari divisi, area, atau kepala divisi..."
                            :clear-url="route('divisi.index', request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.filter-menu :filters="$table->filters()" />
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $divisis->isEmpty()])>
                    <table class="table table-hover mb-0 data-table-grid">
                        <thead>
                            <tr>
                                @foreach ($columns as $column)
                                    <x-data-table.th :column="$column" />
                                @endforeach
                                <th class="text-right col-sticky-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($divisis as $divisi)
                                <tr>
                                    @foreach ($columns as $column)
                                        @php
                                            $key = $column['key'];
                                            $text = match ($key) {
                                                'area' => $divisi->area?->name,
                                                'kepala' => $divisi->manager?->nama_lengkap,
                                                default => null,
                                            };
                                        @endphp
                                        @switch($key)
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    <a href="{{ route('divisi.edit', $divisi) }}" class="dt-primary-link dt-truncate" title="{{ $divisi->name }}">{{ $divisi->name }}</a>
                                                </td>
                                                @break
                                            @case('karyawan')
                                                <td data-col="karyawan" class="dt-num">{{ $divisi->users_count }}</td>
                                                @break
                                            @case('ditambahkan')
                                                <td data-col="ditambahkan" class="dt-num">{!! $divisi->created_at ? e($divisi->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                                @break
                                            @default
                                                <td data-col="{{ $key }}">
                                                    @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                                </td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('divisi.edit', $divisi) }}" class="btn btn-default btn-xs">Edit</a>
                                            <form action="{{ route('divisi.destroy', $divisi) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus divisi '.$divisi->name.'?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            @if ($table->isNarrowed())
                                                <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada divisi yang cocok dengan pencarian atau filter ini.">
                                                    <a href="{{ route('divisi.index') }}" class="btn btn-default btn-sm">Tampilkan semua divisi</a>
                                                </x-empty-state>
                                            @else
                                                <x-empty-state icon="fa-sitemap" title="Belum ada divisi" text="Tambahkan divisi pertama untuk mengelompokkan karyawan."><button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#addDivisi">Tambah Divisi</button></x-empty-state>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-data-table.footer :items="$divisis" noun="divisi" :table="$table" />
            </x-data-table>
        </div>
    </section>

    <!-- Modal -->
    <form action="{{ route('divisi.store') }}" method="POST">
        @csrf
        <div class="modal fade" id="addDivisi" tabindex="-1" aria-labelledby="addDivisiLabel" aria-hidden="true" @if ($errors->any()) data-show-on-load @endif>
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addDivisiLabel">Tambah Divisi</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="name">Nama Divisi <span class="text-danger">*</span></label>
                            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                                value="{{ old('name') }}" placeholder="Contoh: Human Capital" maxlength="255" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group">
                            <label for="area_id">Area</label>
                            <select class="custom-select select2 @error('area_id') is-invalid @enderror" id="area_id" name="area_id" style="width: 100%;">
                                <option value="">-- Tanpa Area --</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}" @selected((string) old('area_id') === (string) $area->id)>{{ $area->name }}</option>
                                @endforeach
                            </select>
                            @error('area_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label for="manager_id">Kepala Divisi</label>
                            <select class="custom-select select2 @error('manager_id') is-invalid @enderror" id="manager_id" name="manager_id" style="width: 100%;">
                                <option value="">-- Belum Ada --</option>
                                @foreach ($managers as $manager)
                                    <option value="{{ $manager->id }}" @selected((string) old('manager_id') === (string) $manager->id)>{{ $manager->nama_lengkap }}</option>
                                @endforeach
                            </select>
                            @error('manager_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                            <small class="form-text text-muted">Disarankan sebagai approval line default karyawan divisi ini.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<style>
    .table-empty-wrap { container-type: inline-size; }
    .table-empty-wrap .table tbody td.table-empty-cell { padding: 0 !important; }
    .table-empty-sticky { position: sticky; left: 0; width: min(100%, 100vw); width: 100cqi; max-width: 100%; }
</style>
@endsection
