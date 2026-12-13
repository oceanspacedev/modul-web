@extends('layout.main_template')

@php
    $stages = old('stages', $category->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->all());
    $usageById = $category->stages->mapWithKeys(fn ($s) => [$s->id => $stageUsage[$s->name] ?? 0]);
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Edit Kategori" :subtitle="$category->label()"
            :breadcrumbs="['Kategori Dokumen' => route('document-category.index'), $category->code => null]">
            <x-slot:actions>
                <a href="{{ route('document-category.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                <a href="{{ route('document-category.request-form.edit', $category) }}" class="btn btn-default"><i class="fas fa-list-alt"></i> Form Pengajuan</a>
                <a href="{{ route('document-category.builder-steps.edit', $category) }}" class="btn btn-default"><i class="fas fa-magic"></i> Langkah Builder</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <form action="{{ route('document-category.update', $category) }}" method="POST" id="categoryForm" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="row">
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title">Kategori</h3></div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-5">
                                    <label for="code">Kode</label>
                                    <input type="text" class="form-control @error('code') is-invalid @enderror" id="code" name="code" maxlength="30" required
                                        value="{{ old('code', $category->code) }}" @readonly($inUse)>
                                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="form-group col-7">
                                    <label for="name">Nama</label>
                                    <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="100" required value="{{ old('name', $category->name) }}">
                                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            @if ($inUse)<p class="small text-muted mt-n2">Kode terkunci karena sudah dipakai dokumen.</p>@endif

                            <div class="form-group">
                                <label for="description">Keterangan <span class="text-muted font-weight-normal">(tampil di form)</span></label>
                                <input type="text" class="form-control @error('description') is-invalid @enderror" id="description" name="description" maxlength="300" value="{{ old('description', $category->description) }}">
                                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <div class="form-group">
                                <label for="example">File contoh</label>
                                @if ($category->hasExample())
                                    <div class="d-flex align-items-center gap-2 mb-2 small">
                                        <i class="far fa-file flex-shrink-0"></i>
                                        <a href="{{ route('document-request.example', $category) }}" target="_blank" class="text-truncate min-w-0">{{ $category->exampleFileName() }}</a>
                                        @if ($category->hasUploadedExample())
                                            <div class="custom-control custom-checkbox ml-auto flex-shrink-0">
                                                <input type="checkbox" class="custom-control-input" id="remove_example" name="remove_example" value="1" @checked(old('remove_example'))>
                                                <label class="custom-control-label" for="remove_example">Hapus</label>
                                            </div>
                                        @else
                                            <span class="text-muted ml-auto flex-shrink-0">bawaan</span>
                                        @endif
                                    </div>
                                @endif
                                <x-file-dropzone name="example" id="example" compact :max-mb="20"
                                    :extensions="['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png']"
                                    types="PDF, Word, Excel, PowerPoint, atau gambar"
                                    :title="$category->hasExample() ? 'Klik atau seret file pengganti ke sini' : 'Klik untuk pilih atau seret file ke sini'" />
                            </div>

                            <div class="form-group">
                                <label for="template">Template pengisian <span class="text-muted font-weight-normal">(opsional)</span></label>
                                @if ($category->hasTemplate())
                                    <div class="d-flex align-items-center gap-2 mb-2 small">
                                        <i class="far fa-file-word flex-shrink-0"></i>
                                        <a href="{{ route('document-request.template', $category) }}" class="text-truncate min-w-0">{{ $category->template_name }}</a>
                                        <div class="custom-control custom-checkbox ml-auto flex-shrink-0">
                                            <input type="checkbox" class="custom-control-input" id="remove_template" name="remove_template" value="1" @checked(old('remove_template'))>
                                            <label class="custom-control-label" for="remove_template">Hapus</label>
                                        </div>
                                    </div>
                                @endif
                                <x-file-dropzone name="template" id="template" compact :max-mb="10"
                                    :extensions="['doc', 'docx', 'xls', 'xlsx', 'pdf']"
                                    types="Word, Excel, atau PDF"
                                    :title="$category->hasTemplate() ? 'Klik atau seret file pengganti ke sini' : 'Klik untuk pilih atau seret file ke sini'" />
                                <small class="form-text text-muted">Bila diisi, pemohon mengunduh template ini, mengisinya, lalu mengunggahnya kembali. File contoh menjadi contoh pengisiannya. Tombol unduhnya tampil di kolom file yang dicentang "Tampilkan tombol unduh template" di <a href="{{ route('document-category.request-form.edit', $category) }}">Form Pengajuan</a>.</small>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-8">
                                    @php($picIds = array_map('intval', (array) old('pic_user_ids', $category->pics->modelKeys())))
                                    <label class="d-block">PIC bawaan</label>
                                    @forelse ($team as $member)
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox" class="custom-control-input" id="pic-{{ $member->id }}" name="pic_user_ids[]" value="{{ $member->id }}" @checked(in_array($member->id, $picIds, true))>
                                            <label class="custom-control-label font-weight-normal" for="pic-{{ $member->id }}">{{ $member->nama_lengkap }}</label>
                                        </div>
                                    @empty
                                        <div class="small text-muted">Belum ada anggota tim OD.</div>
                                    @endforelse
                                    @if ($errors->has('pic_user_ids') || $errors->has('pic_user_ids.*'))
                                        <div class="invalid-feedback d-block">{{ $errors->first('pic_user_ids') ?: $errors->first('pic_user_ids.*') }}</div>
                                    @endif
                                    <small class="form-text text-muted">Pengajuan baru otomatis di-plot ke PIC ini. Bila dipilih lebih dari satu, bergiliran ke yang pengajuan berjalannya paling sedikit.</small>
                                </div>
                                <div class="form-group col-4">
                                    <label for="sort">Urutan</label>
                                    <input type="number" class="form-control @error('sort') is-invalid @enderror" id="sort" name="sort" min="0" max="999" value="{{ old('sort', $category->sort) }}">
                                    @error('sort')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="custom-control custom-switch mb-2">
                                <input type="checkbox" class="custom-control-input" id="is_active" name="is_active" value="1" @checked(old('is_active', $category->is_active))>
                                <label class="custom-control-label" for="is_active">Tampil di form permintaan</label>
                            </div>
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="needs_observation" name="needs_observation" value="1" @checked(old('needs_observation', $category->needs_observation))>
                                <label class="custom-control-label" for="needs_observation">Butuh jadwal observasi</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-header d-flex align-items-center">
                            <h3 class="card-title">Tahapan</h3>
                            <span class="ml-auto small text-muted">Tahap terakhir = selesai</span>
                        </div>
                        <div class="card-body p-0">
                            @foreach ($errors->get('stages') as $message)
                                <div class="alert alert-danger m-3">{{ $message }}</div>
                            @endforeach
                            <div class="table-responsive">
                                <table class="table mb-0">
                                    <tbody id="stageList">
                                        @foreach ($stages as $key => $stage)
                                            @include('document-category._stage', ['key' => $key, 'stage' => $stage, 'used' => $usageById[$stage['id'] ?? 0] ?? 0])
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <button type="button" class="btn btn-default btn-sm" id="addStage"><i class="fas fa-plus"></i> Tambah tahap</button>
                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('document-category.index') }}" class="btn btn-default">Batal</a>
                                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>

<template id="stageTemplate">
    @include('document-category._stage', ['key' => '__KEY__', 'stage' => [], 'used' => 0])
</template>
@endsection

@section('footer')
<script>
    (function () {
        const list = document.getElementById('stageList');
        const max = {{ App\Models\DocumentCategory::MAX_STAGES }};
        const min = {{ App\Models\DocumentCategory::MIN_STAGES }};

        function renumber() {
            const rows = [...list.querySelectorAll('[data-stage-row]')];
            rows.forEach((row, i) => {
                row.querySelector('[data-stage-number]').textContent = i + 1;
                row.querySelector('[data-move="up"]').disabled = i === 0;
                row.querySelector('[data-move="down"]').disabled = i === rows.length - 1;
                const remove = row.querySelector('[data-remove]');
                remove.disabled = row.dataset.used !== '0' || rows.length <= min;
            });
            document.getElementById('addStage').disabled = rows.length >= max;
        }

        document.getElementById('addStage').addEventListener('click', () => {
            list.insertAdjacentHTML('beforeend', document.getElementById('stageTemplate').innerHTML.replaceAll('__KEY__', 'n' + Date.now()));
            renumber();
            list.lastElementChild.querySelector('input[name$="[name]"]').focus();
        });

        list.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) return;
            const row = button.closest('[data-stage-row]');
            if (button.dataset.move === 'up' && row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
            if (button.dataset.move === 'down' && row.nextElementSibling) row.parentNode.insertBefore(row.nextElementSibling, row);
            if (button.hasAttribute('data-remove')) row.remove();
            renumber();
        });

        renumber();
    })();
</script>
@endsection
