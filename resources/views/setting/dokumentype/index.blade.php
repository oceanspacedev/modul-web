@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Tipe Dokumen" subtitle="Kategori yang dipakai untuk mengelompokkan dokumen." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#adddokumentype">
                        <i class="fas fa-plus"></i> Tambah Tipe Dokumen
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
                    <form action="{{ route('dokumentype.index') }}" method="GET" class="ml-auto m-0" role="search" style="width: 280px; max-width: 100%;">
                        <x-search-field placeholder="Cari tipe dokumen..." :clear-url="route('dokumentype.index')" />
                    </form>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-head-fixed text-nowrap">
                        <thead>
                            <tr>
                                <th style="width: 60px;" class="text-center">No</th>
                                <th>Nama Tipe Dokumen</th>
                                <th style="width: 140px;" class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($dokumentypes as $dokumentype)
                                <tr>
                                    <td class="text-center text-muted">{{ $dokumentypes->firstItem() + $loop->index }}</td>
                                    <td><strong>{{ $dokumentype->name }}</strong></td>
                                    <td class="text-right">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('dokumentype.edit', $dokumentype) }}" class="btn btn-default btn-xs">Edit</a>
                                            <form action="{{ route('dokumentype.destroy', $dokumentype) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus tipe dokumen '.$dokumentype->name.'?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-wrap">
                                        @if (filled(request('search')))
                                            <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada tipe dokumen yang cocok dengan pencarian ini." />
                                        @else
                                            <x-empty-state icon="fa-folder" title="Belum ada tipe dokumen" text="Tambahkan tipe dokumen pertama untuk mengelompokkan dokumen."><button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#adddokumentype">Tambah Tipe Dokumen</button></x-empty-state>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-list-footer :items="$dokumentypes" noun="tipe dokumen" />
            </div>
        </div>
    </section>

    <!-- Modal -->
    <form action="{{ route('dokumentype.store') }}" method="POST">
        @csrf
        <div class="modal fade" id="adddokumentype" tabindex="-1" aria-labelledby="adddokumentypeLabel" aria-hidden="true" @if ($errors->any()) data-show-on-load @endif>
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="adddokumentypeLabel">Tambah Tipe Dokumen</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group mb-0">
                            <label for="name">Nama Tipe Dokumen <span class="text-danger">*</span></label>
                            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                                value="{{ old('name') }}" placeholder="Contoh: SOP" maxlength="255" required>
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
