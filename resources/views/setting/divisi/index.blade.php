@extends('layout.main_template')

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

            <div class="card">
                {{-- Pencarian dan pembagian halaman dijalankan server; mengetik langsung mencari (lihat layout.footer). --}}
                <div class="card-header filter-toolbar">
                    <form action="{{ route('divisi.index') }}" method="GET" class="ml-auto m-0" role="search" style="width: 280px; max-width: 100%;">
                        <x-search-field placeholder="Cari divisi, area, atau kepala divisi..." :clear-url="route('divisi.index')" />
                    </form>
                </div>
                <div class="card-body table-responsive p-0{{ $divisis->isEmpty() ? ' table-empty-wrap' : '' }}">
                    <table class="table table-head-fixed text-nowrap">
                        <thead>
                            <tr>
                                <th style="width: 60px;" class="text-center">No</th>
                                <th>Nama Divisi</th>
                                <th>Area</th>
                                <th>Kepala Divisi</th>
                                <th>Jumlah Karyawan</th>
                                <th style="width: 140px;" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($divisis as $divisi)
                                <tr>
                                    <td class="text-center text-muted">{{ $divisis->firstItem() + $loop->index }}</td>
                                    <td><strong>{{ $divisi->name }}</strong></td>
                                    <td>{{ $divisi->area->name ?? '-' }}</td>
                                    <td>{{ $divisi->manager->nama_lengkap ?? '-' }}</td>
                                    <td>{{ $divisi->users_count }}</td>
                                    <td class="text-right">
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
                                    <td colspan="6" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            @if (filled(request('search')))
                                                <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada divisi yang cocok dengan pencarian ini." />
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
                <x-list-footer :items="$divisis" noun="divisi" />
            </div>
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
