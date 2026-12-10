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

            @include('setting.partials.master-table', [
                'routeBase' => 'dokumentype', 'noun' => 'tipe dokumen', 'emptyIcon' => 'fa-folder',
                'emptyText' => 'Tambahkan tipe dokumen pertama untuk mengelompokkan dokumen.', 'addLabel' => 'Tambah Tipe Dokumen', 'addTarget' => '#adddokumentype',
            ])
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
