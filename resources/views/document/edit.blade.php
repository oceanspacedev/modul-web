@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header class="text-break" title="Edit Dokumen" :subtitle="$document->name" :breadcrumbs="['Dokumen' => route('document.index'), $document->name => null, 'Edit' => null]">
                <x-slot:actions>
                    <span class="badge badge-secondary">v{{ $document->version ?? 1 }}</span>
                    <a href="{{ $document->file_url }}" target="_blank" class="btn btn-default">
                        <i class="fas fa-external-link-alt"></i> Buka File
                    </a>
                    <a href="{{ route('document.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <form action="{{ route('document.update', $document) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Informasi Dokumen</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label for="file">
                                Upload Versi Baru <span class="badge badge-secondary ml-1">v{{ ($document->version ?? 1) + 1 }}</span>
                            </label>
                            <x-file-dropzone name="file" title="Klik atau seret versi baru ke sini" />
                            <small class="form-text text-muted">Kosongkan jika file tidak berubah.</small>
                        </div>

                        <div class="form-group">
                            <label for="change_note">Catatan Revisi</label>
                            <input type="text" class="form-control @error('change_note') is-invalid @enderror" id="change_note" name="change_note"
                                value="{{ old('change_note') }}" placeholder="Catatan perubahan (opsional)">
                            <x-field-error name="change_note" />
                        </div>

                        <div class="row">
                            <div class="col-lg-4 form-group">
                                <label for="document_type">Tipe Dokumen <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('document_type') is-invalid @enderror" name="document_type" id="document_type" style="width: 100%;" required>
                                    @foreach ($documentypes as $documentype)
                                        <option value="{{ $documentype->id }}" @selected((string) old('document_type', $document->document_type) === (string) $documentype->id)>
                                            {{ $documentype->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-field-error name="document_type" />
                            </div>

                            <div class="col-lg-4 form-group">
                                <label for="divisi_id">Divisi <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('divisi_id') is-invalid @enderror" name="divisi_id" id="divisi_id" style="width: 100%;" required>
                                    <option value="">Pilih Divisi...</option>
                                    @foreach ($divisis as $divisi)
                                        <option value="{{ $divisi->id }}" @selected((string) old('divisi_id', $document->divisi_id) === (string) $divisi->id)>
                                            {{ $divisi->name }}</option>
                                    @endforeach
                                </select>
                                <x-field-error name="divisi_id" />
                            </div>

                            <div class="col-lg-4 form-group">
                                <label for="jabatan_id">Jabatan <span class="text-danger">*</span></label>
                                <select class="custom-select select2 @error('jabatan_id') is-invalid @enderror" name="jabatan_id" id="jabatan_id" style="width: 100%;" required>
                                    <option value="0" @selected((string) old('jabatan_id', $document->jabatan_id ?? 0) === '0')>SEMUA JABATAN</option>
                                    @foreach ($jabatans as $jabatan)
                                        <option value="{{ $jabatan->id }}" @selected((string) old('jabatan_id', $document->jabatan_id) === (string) $jabatan->id)>
                                            {{ $jabatan->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-field-error name="jabatan_id" />
                            </div>
                        </div>

                        @include('learning_module.partials.quiz-rules-fields', ['quiz' => $quiz])
                    </div>
                    <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
                        <a href="{{ route('document.index') }}" class="btn btn-default">Batal</a>
                        <button type="submit" class="btn btn-primary">
                            Simpan Perubahan
                        </button>
                    </div>
                </div>
            </form>

            {{-- TABEL RIWAYAT VERSI DOKUMEN --}}
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-history"></i> Riwayat Versi</h3>
                    <span class="badge badge-secondary">{{ $document->versions->count() }}</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width: 80px;" class="text-center">Versi</th>
                                <th>File</th>
                                <th>Catatan</th>
                                <th style="width: 120px;">Oleh</th>
                                <th style="width: 140px;">Tanggal</th>
                                <th style="width: 80px;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($document->versions as $index => $ver)
                                @php $isLatest = ($index === 0); @endphp
                                <tr>
                                    <td class="text-center">
                                        <span class="badge {{ $isLatest ? 'badge-success' : 'badge-secondary' }}">
                                            v{{ $ver->version_number }}
                                        </span>
                                    </td>
                                    <td>
                                        <i class="fas fa-file-pdf text-muted mr-1"></i>
                                        {{ $ver->file_name }}
                                    </td>
                                    <td>{{ $ver->change_note ?: '-' }}</td>
                                    <td class="text-muted">{{ $ver->created_by ?: 'Admin' }}</td>
                                    <td>{{ $ver->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="text-center">
                                        <a href="{{ $ver->file_url }}" target="_blank" class="btn btn-xs btn-default" title="Buka File">
                                            <i class="fas fa-eye"></i> Buka
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <x-empty-state icon="fa-history" title="Belum ada riwayat" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
@endsection
