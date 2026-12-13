@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Tambah Dokumen" subtitle="Unggah dokumen PDF dan tentukan divisi serta jabatan yang dapat membukanya." :breadcrumbs="['Dokumen' => route('document.index'), 'Tambah' => null]">
                <x-slot:actions>
                    <a href="{{ route('document.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <form action="{{ route('document.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Informasi Dokumen</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label for="file">File Dokumen <span class="text-danger">*</span></label>
                            <x-file-dropzone name="file" required />
                        </div>
                        <div class="row">
                            <div class="col-lg-6 form-group">
                                <label for="document_type">Tipe Dokumen <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('document_type') is-invalid @enderror" name="document_type" id="document_type" style="width: 100%;"
                                    required>
                                    @foreach ($documentypes as $documentype)
                                        <option value="{{ $documentype->id }}" @selected(old('document_type') == $documentype->id)>{{ $documentype->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-field-error name="document_type" />
                                @if ($documentypes->isEmpty())
                                    <small class="form-text text-danger">
                                        Belum ada tipe dokumen. Tambahkan dulu di <a href="{{ route('dokumentype.index') }}">Master Data › Tipe Dokumen</a>.
                                    </small>
                                @endif
                            </div>
                            <div class="col-lg-6 form-group">
                                <label for="change_note">Catatan</label>
                                <input type="text" class="form-control @error('change_note') is-invalid @enderror" id="change_note" name="change_note" value="{{ old('change_note') }}"
                                    placeholder="Catatan versi (opsional)">
                                <x-field-error name="change_note" />
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-lg-6 form-group mb-lg-0">
                                <label for="jabatan_id">Jabatan <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('jabatan_id') is-invalid @enderror" multiple="multiple" name="jabatan_id[]" data-placeholder="Cari jabatan..."
                                    id="jabatan_id" style="width: 100%;" required>
                                    <option value="0" @selected(in_array('0', (array) old('jabatan_id', []), true))>SEMUA JABATAN</option>
                                    @foreach ($jabatans as $jabatan)
                                        <option value="{{ $jabatan->id }}" @selected(in_array((string) $jabatan->id, array_map('strval', (array) old('jabatan_id', [])), true))>{{ $jabatan->name }}</option>
                                    @endforeach
                                </select>
                                <x-field-error name="jabatan_id[]" />
                                <small class="form-text text-muted">Beberapa jabatan = satu dokumen per jabatan, masing-masing dengan soal sendiri.</small>
                            </div>
                            <div class="col-lg-6 form-group mb-0">
                                <label for="divisi_id">Divisi <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('divisi_id') is-invalid @enderror" name="divisi_id" style="width: 100%;"
                                    id="divisi_id" required>
                                    <option value="">Pilih Divisi...</option>
                                    @foreach ($divisis as $divisi)
                                        <option value="{{ $divisi->id }}" @selected(old('divisi_id') == $divisi->id)>
                                            {{ $divisi->name }}</option>
                                    @endforeach
                                </select>
                                <x-field-error name="divisi_id" />
                            </div>
                        </div>

                        <div class="mt-3">
                            @include('learning_module.partials.quiz-rules-fields', ['quiz' => null])
                        </div>
                    </div>
                    <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
                        <a href="{{ route('document.index') }}" class="btn btn-default">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </div>
            </form>
        </div>
    </section>
@endsection
