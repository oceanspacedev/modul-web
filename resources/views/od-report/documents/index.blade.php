@extends('layout.main_template')

@php
    $isLeader = auth()->user()->can('manage-od-report');
    $chipUrl = fn ($status) => route('od-report.documents.index', array_filter([...request()->except(['status', 'page']), 'status' => $status]));
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Approval Dokumen" :subtitle="$isLeader ? 'Dokumen yang dicatat manual oleh tim OD (pengajuan karyawan ada di Permintaan Masuk)' : 'Dokumen yang Anda catat manual (pengajuan karyawan ada di Permintaan Masuk)'" eyebrow="Dokumen">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addDocumentModal">
                    <i class="fas fa-plus"></i> Tambah Dokumen
                </button>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />
        @foreach ($errors->getBag('status')->all() as $message)
            <div class="alert alert-danger">{{ $message }}</div>
        @endforeach

        <div class="card">
            <div class="card-header filter-toolbar">
                <div class="btn-group btn-group-sm filter-tabs flex-wrap">
                    <a href="{{ $chipUrl(null) }}" class="btn {{ request('status') ? 'btn-default' : 'btn-secondary active' }}">Semua ({{ $counts->sum() }})</a>
                    @foreach ($statuses as $status)
                        <a href="{{ $chipUrl($status->id) }}" class="btn {{ (int) request('status') === $status->id ? 'btn-secondary active' : 'btn-default' }}">{{ $status->name }} ({{ $counts[$status->id] ?? 0 }})</a>
                    @endforeach
                </div>
                <form action="{{ route('od-report.documents.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2 ml-auto m-0">
                    @if (request('status'))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                    <select name="jenis" class="custom-select custom-select-sm" style="width: 150px;" onchange="this.form.submit()" aria-label="Jenis">
                        <option value="">Semua jenis</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->code }}" @selected(request('jenis') === $category->code)>{{ $category->code }}</option>
                        @endforeach
                    </select>
                    <select name="sort" class="custom-select custom-select-sm" style="width: 170px;" onchange="this.form.submit()" aria-label="Urutkan">
                        @foreach (App\Http\Controllers\OdDocumentController::SORTS as $value => $label)
                            <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-search-field placeholder="Cari judul..." style="width: 220px; max-width: 100%;"
                        :clear-url="route('od-report.documents.index', request()->except(['search', 'page']))" />
                </form>
            </div>

            <div class="card-body table-responsive p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Dokumen</th>
                            <th>Jenis</th>
                            <th>Badan Usaha</th>
                            <th>Diajukan</th>
                            <th>Catatan</th>
                            <th style="width: 170px;">Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($documents as $document)
                            @php($canEdit = $document->canBeEditedBy(auth()->user()))
                            <tr>
                                <td style="white-space: normal; min-width: 240px;">
                                    <strong>{{ $document->title }}</strong>
                                    @if ($document->hasFile())
                                        <a href="{{ route('od-report.documents.file', $document) }}" target="_blank" class="ml-1" title="{{ $document->file_name }}"><i class="fas fa-paperclip"></i></a>
                                    @endif
                                    @if ($document->activities_count)
                                        <div class="small text-muted"><i class="fas fa-tasks"></i> {{ $document->activities_count }} aktivitas</div>
                                    @endif
                                </td>
                                <td>{{ $document->jenis }}</td>
                                <td>{{ $document->badan_usaha }}</td>
                                <td>
                                    {{ $document->submitted_at->format('d/m/Y') }}
                                    @if ($document->received_at)
                                        <div class="small text-muted">Selesai {{ $document->received_at->format('d/m/Y') }}</div>
                                    @endif
                                </td>
                                <td class="small text-break" style="white-space: pre-line; min-width: 180px; max-width: 280px;">{{ $document->catatan ?: '-' }}</td>
                                <td>
                                    @if ($canEdit)
                                        <form action="{{ route('od-report.documents.status', $document) }}" method="POST" class="m-0">
                                            @csrf
                                            @method('PATCH')
                                            <select name="od_document_status_id" class="custom-select custom-select-sm" aria-label="Status {{ $document->title }}" data-status-select>
                                                @foreach ($statuses as $status)
                                                    <option value="{{ $status->id }}" @selected($status->id === $document->od_document_status_id)>{{ $status->name }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="badge {{ $document->status->badgeClass() }}">{{ $document->status->name }}</span>
                                    @endif
                                </td>
                                <td class="text-right text-nowrap">
                                    @if ($canEdit)
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('od-report.documents.edit', $document) }}" class="btn btn-default btn-xs">Edit</a>
                                            <form action="{{ route('od-report.documents.destroy', $document) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus dokumen '.$document->title.'?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <x-empty-state icon="fa-file-signature" title="Belum ada dokumen" text="Tambah dokumen atau ubah filter." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-list-footer :items="$documents" noun="dokumen" />
        </div>
    </div>
</section>

<div class="modal fade" id="addDocumentModal" tabindex="-1" role="dialog" aria-labelledby="addDocumentTitle" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form action="{{ route('od-report.documents.store') }}" method="POST" class="modal-content" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="addDocumentTitle">Tambah Dokumen</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                @include('od-report.documents._fields', ['document' => null])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer')
<script>
    $(function () {
        @if ($errors->getBag('default')->any())
            $('#addDocumentModal').modal('show');
        @endif

        $('[data-status-select]').on('change', function () { this.form.submit(); });
    });
</script>
@endsection
