@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Area" subtitle="Badan usaha yang terdaftar beserta jumlah karyawannya." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addArea">
                        <i class="fas fa-plus"></i> Tambah Area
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
                    <form action="{{ route('area.index') }}" method="GET" class="ml-auto m-0" role="search" style="width: 280px; max-width: 100%;">
                        <x-search-field placeholder="Cari area..." :clear-url="route('area.index')" />
                    </form>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-head-fixed text-nowrap">
                        <thead>
                            <tr>
                                <th style="width: 60px;" class="text-center">No</th>
                                <th>Nama Area</th>
                                <th style="width: 160px;">Jumlah Karyawan</th>
                                <th style="width: 140px;" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($areas as $area)
                                <tr>
                                    <td class="text-center text-muted">{{ $areas->firstItem() + $loop->index }}</td>
                                    <td><strong>{{ $area->name }}</strong></td>
                                    <td>{{ $area->users_count }}</td>
                                    <td class="text-right">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('area.edit', $area) }}" class="btn btn-default btn-xs">Edit</a>
                                            <form action="{{ route('area.destroy', $area) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus area '.$area->name.'?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-wrap">
                                        @if (filled(request('search')))
                                            <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada area yang cocok dengan pencarian ini." />
                                        @else
                                            <x-empty-state icon="fa-building" title="Belum ada area" text="Tambahkan badan usaha pertama untuk mulai mengelompokkan karyawan."><button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#addArea">Tambah Area</button></x-empty-state>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-list-footer :items="$areas" noun="area" />
            </div>
        </div>
    </section>

    <!-- Modal -->
    <form action="{{ route('area.store') }}" method="POST">
        @csrf
        <div class="modal fade" id="addArea" tabindex="-1" aria-labelledby="addAreaLabel" aria-hidden="true" @if ($errors->any()) data-show-on-load @endif>
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addAreaLabel">Tambah Area</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group mb-0">
                            <label for="name">Nama Area <span class="text-danger">*</span></label>
                            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                                value="{{ old('name') }}" placeholder="Contoh: PT Maju Bersama" maxlength="255" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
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
@endsection
