@extends('layout.main_template')

{{-- Jadwal Pelatihan: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\TrainingTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Jadwal Pelatihan" subtitle="Daftar sesi pelatihan beserta pemateri, jadwal, dan pesertanya." eyebrow="Pelatihan / Jadwal Pelatihan">
            <x-slot:actions>
                <a href="{{ route('training.meeting-accounts.index') }}" class="btn btn-default">Akun Meeting</a>
                <a href="/training/create" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Tambah Pelatihan
                </a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <x-data-table :name="App\Support\TrainingTable::KEY" :columns="$columns" class="card">
            <div class="card-header filter-toolbar data-table-toolbar">
                <div class="btn-group btn-group-sm filter-tabs flex-wrap">
                    <a href="{{ $table->statusUrl(null) }}" class="btn {{ $table->activeStatus() === null ? 'btn-secondary active' : 'btn-default' }}">Semua ({{ $stats['total'] }})</a>
                    @foreach ([App\Enums\TrainingStatus::Scheduled, App\Enums\TrainingStatus::Ongoing, App\Enums\TrainingStatus::Completed] as $status)
                        <a href="{{ $table->statusUrl($status->value) }}" class="btn {{ $table->activeStatus() === $status->value ? 'btn-secondary active' : 'btn-default' }}">{{ $status->label() }} ({{ $stats[$status->value] }})</a>
                    @endforeach
                </div>
                <form action="{{ route('training.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari pelatihan atau pemateri..."
                        :clear-url="route('training.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $trainings->isEmpty()])>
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
                        @forelse ($trainings as $t)
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                        $text = match ($key) {
                                            'deskripsi' => $t->description,
                                            'pemateri' => $t->trainer?->nama_lengkap,
                                            'divisi_pemateri' => $t->trainer?->divisi?->name,
                                            'platform' => $t->isOnline() ? ($t->meetingProvider()?->label() ?? 'Online') : 'Tatap muka',
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('topik')
                                            <td data-col="topik" class="dt-col-primary">
                                                <a href="{{ route('training.show', $t) }}" class="dt-primary-link dt-truncate dt-truncate-wide" title="{{ $t->title }}">{{ $t->title }}</a>
                                            </td>
                                            @break
                                        @case('tanggal')
                                            <td data-col="tanggal" class="dt-num">{{ $t->training_date->format('d/m/Y') }}</td>
                                            @break
                                        @case('waktu')
                                            <td data-col="waktu" class="dt-num">{{ substr($t->start_time, 0, 5) }} – {{ substr($t->end_time, 0, 5) }} WIB</td>
                                            @break
                                        @case('tautan')
                                            <td data-col="tautan">
                                                @if ($t->meeting_link)
                                                    <a href="{{ $t->meeting_link }}" target="_blank" rel="noopener" class="btn btn-default btn-xs">
                                                        <i class="fas fa-video" aria-hidden="true"></i> Buka {{ $t->meetingPlatformLabel() }}
                                                    </a>
                                                @else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('peserta')
                                            <td data-col="peserta" class="dt-num">{{ $t->participants_count }}</td>
                                            @break
                                        @case('status')
                                            <td data-col="status"><x-training-status-badge :status="$t->status" /></td>
                                            @break
                                        @case('dibuat')
                                            <td data-col="dibuat" class="dt-num">{!! $t->created_at ? e($t->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                                <td class="text-right text-nowrap col-sticky-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('training.show', $t) }}" class="btn btn-default btn-xs">Detail</a>
                                        <div class="dropdown">
                                            <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown" data-boundary="window" aria-haspopup="true" aria-expanded="false">
                                                Aksi
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                <a class="dropdown-item" href="/training/{{ $t->id }}/questions">Kelola Soal Kuis</a>
                                                <a class="dropdown-item btn-upload-video-shortcut" href="javascript:void(0)" data-toggle="modal" data-target="#uploadTrainingVideoModal" data-id="{{ $t->id }}" data-title="{{ $t->title }}" data-date="{{ $t->training_date->format('d F Y') }}">
                                                    Upload Video Materi
                                                </a>
                                                <a class="dropdown-item" href="/training/{{ $t->id }}/edit">Edit Pelatihan</a>
                                                <div class="dropdown-divider"></div>
                                                <form action="{{ route('training.destroy', $t) }}" method="POST" class="m-0" data-confirm="Hapus jadwal pelatihan ini?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger">Hapus Pelatihan</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada pelatihan yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                <a href="{{ route('training.index') }}" class="btn btn-default btn-sm">Tampilkan semua pelatihan</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-chalkboard-teacher" title="Belum ada jadwal pelatihan" text="Buat sesi pelatihan pertama untuk mulai mengundang peserta.">
                                                <a href="/training/create" class="btn btn-primary">
                                                    <i class="fas fa-plus"></i> Tambah Pelatihan
                                                </a>
                                            </x-empty-state>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-data-table.footer :items="$trainings" noun="pelatihan" :table="$table" />
        </x-data-table>
    </div>
</section>

{{-- MODAL UPLOAD VIDEO MATERI PELATIHAN (INDEX SHORTCUT) --}}
<div class="modal fade" id="uploadTrainingVideoModal" tabindex="-1" role="dialog" aria-labelledby="uploadTrainingVideoModalLabel" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div class="min-w-0 pr-2">
                    <h5 class="modal-title" id="uploadTrainingVideoModalLabel">Upload Video Materi Pelatihan</h5>
                    <small class="text-muted">Video akan otomatis masuk ke Galeri Video Materi dengan judul pelatihan ini.</small>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
            </div>
            <form action="{{ route('video.store') }}" method="POST" enctype="multipart/form-data" id="uploadTrainingVideoIndexForm">
                @csrf
                <input type="hidden" name="training_id" id="indexModalTrainingId" value="">
                <input type="hidden" name="redirect_to" value="{{ request()->fullUrl() }}">

                <div class="modal-body">
                    {{-- Judul Video Otomatis --}}
                    <div class="form-group">
                        <label for="indexModalVideoTitle">Judul Video Materi <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="indexModalVideoTitle" class="form-control" required placeholder="Judul video...">
                        <small class="text-muted">Terisi otomatis sesuai judul sesi pelatihan yang dipilih.</small>
                    </div>

                    {{-- Pilihan Tipe Video: Upload File vs Tautan Link --}}
                    <div class="form-group">
                        <label class="d-block">Sumber Video <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="custom-control custom-radio">
                                <input type="radio" id="indexTypeFile" name="video_type" value="file" class="custom-control-input" checked onchange="toggleVideoTypeInIndex('file')">
                                <label class="custom-control-label" for="indexTypeFile">Upload file video</label>
                            </div>
                            <div class="custom-control custom-radio">
                                <input type="radio" id="indexTypeLink" name="video_type" value="link" class="custom-control-input" onchange="toggleVideoTypeInIndex('link')">
                                <label class="custom-control-label" for="indexTypeLink">Tautan / link (YouTube, Drive, Zoom)</label>
                            </div>
                        </div>
                    </div>

                    {{-- Group 1: File Input --}}
                    <div class="form-group" id="indexFileInputGroup">
                        <label for="indexVideoFileInput">File Video Rekaman <span class="text-danger">*</span></label>
                        <x-file-dropzone name="video_file" id="indexVideoFileInput" :extensions="['mp4', 'webm', 'ogg', 'mov', 'mkv']"
                            :max-mb="2048" types="MP4, WebM, OGG, MOV, atau MKV" compact required />
                    </div>

                    {{-- Group 2: Link Input --}}
                    <div class="form-group" id="indexLinkInputGroup" style="display: none;">
                        <label for="indexVideoLinkInput">URL / Tautan Video <span class="text-danger">*</span></label>
                        <input type="url" name="video_link" id="indexVideoLinkInput" class="form-control" placeholder="https://www.youtube.com/watch?v=... atau https://drive.google.com/file/d/...">
                        <small class="text-muted">Mendukung link YouTube, Zoom Cloud Recording, atau Google Drive.</small>
                    </div>

                    {{-- Deskripsi Otomatis --}}
                    <div class="form-group">
                        <label for="indexModalVideoDesc">Deskripsi & Catatan Sesi <span class="text-muted">(opsional)</span></label>
                        <textarea name="description" id="indexModalVideoDesc" class="form-control" rows="3" placeholder="Rangkuman materi atau topik yang dibahas..."></textarea>
                    </div>

                    {{-- Thumbnail Cover (Opsional) --}}
                    <div class="form-group mb-0">
                        <label for="indexThumbInput">Cover / Thumbnail Video <span class="text-muted">(opsional)</span></label>
                        <x-file-dropzone name="thumbnail" id="indexThumbInput" :extensions="['jpg', 'jpeg', 'png', 'webp']"
                            :max-mb="5" types="JPG, PNG, atau WebP" compact />
                        <small class="text-muted">Biarkan kosong jika ingin menggunakan cover video bawaan sistem.</small>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnIndexSubmitVideo">
                        <i class="fas fa-cloud-upload-alt"></i> Simpan & Publikasikan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleVideoTypeInIndex(type) {
    var fileGroup = document.getElementById('indexFileInputGroup');
    var linkGroup = document.getElementById('indexLinkInputGroup');
    var fileInput = document.getElementById('indexVideoFileInput');
    var linkInput = document.getElementById('indexVideoLinkInput');

    if (type === 'file') {
        fileGroup.style.display = 'block';
        linkGroup.style.display = 'none';
        fileInput.setAttribute('required', 'required');
        linkInput.removeAttribute('required');
    } else {
        fileGroup.style.display = 'none';
        linkGroup.style.display = 'block';
        fileInput.removeAttribute('required');
        linkInput.setAttribute('required', 'required');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // When clicking shortcut upload video button in table
    $('.btn-upload-video-shortcut').on('click', function() {
        var id = $(this).attr('data-id') || '';
        var title = $(this).attr('data-title') || '';
        var date = $(this).attr('data-date') || '';

        $('#indexModalTrainingId').val(id);
        $('#indexModalVideoTitle').val(title);
        $('#indexModalVideoDesc').val('Rekaman video materi sesi pelatihan ' + title + ' yang dilaksanakan pada ' + date + '.');
    });

    var form = document.getElementById('uploadTrainingVideoIndexForm');
    if (form) {
        var isSubmitting = false;
        var btn = document.getElementById('btnIndexSubmitVideo');
        var defaultBtnHtml = btn ? btn.innerHTML : '';

        function resetUploadSubmitState() {
            isSubmitting = false;
            form.style.pointerEvents = '';
            if (btn) {
                btn.disabled = false;
                btn.style.pointerEvents = '';
                btn.innerHTML = defaultBtnHtml;
            }
        }

        window.addEventListener('pageshow', resetUploadSubmitState);
        if (typeof $ !== 'undefined') {
            $('#uploadTrainingVideoModal').on('show.bs.modal', resetUploadSubmitState);
        }

        form.addEventListener('submit', function(e) {
            if (!form.checkValidity()) {
                return;
            }
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            isSubmitting = true;
            if (btn) {
                btn.style.pointerEvents = 'none';
                btn.innerHTML = '<span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span> Mengunggah Video, mohon tunggu...';
                setTimeout(function() {
                    btn.disabled = true;
                }, 50);
            }
            form.style.pointerEvents = 'none';
        });
    }
});
</script>
@endsection
