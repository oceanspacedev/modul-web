@extends('layout.main_template')

@php
    $isLeader = auth()->user()->can('Manage:OdReport');
    // Satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\OdDocumentTable).
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Approval Dokumen" :subtitle="$isLeader ? 'Dokumen yang dicatat manual oleh tim OD (pengajuan karyawan ada di Permintaan Masuk)' : 'Dokumen yang Anda catat manual (pengajuan karyawan ada di Permintaan Masuk)'" eyebrow="Dokumen">
            <x-slot:actions>
                @if ($years->isNotEmpty())
                    <form action="{{ route('od-report.export') }}" method="POST" class="dropdown m-0">
                        @csrf
                        <input type="hidden" name="type" value="yearly">
                        <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <i class="fas fa-file-excel"></i> Ekspor Achievement Tahunan
                        </button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <h6 class="dropdown-header">Satu file: SOP, SE &amp; MEMO, IK, Job Desk</h6>
                            @foreach ($years as $year)
                                <button type="submit" name="tahun" value="{{ $year }}" class="dropdown-item">Tahun {{ $year }}</button>
                            @endforeach
                            @if ($isLeader)
                                <div class="dropdown-divider"></div>
                                @if ($sheetConnected)
                                    <span class="dropdown-item-text small text-muted">Data terbaru diambil dulu dari sheet Approval Document.</span>
                                @else
                                    <a href="{{ route('od-report.settings.index') }}" class="dropdown-item small">Hubungkan sheet Approval Document</a>
                                @endif
                            @endif
                        </div>
                    </form>
                @endif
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

        <x-data-table :name="App\Support\OdDocumentTable::KEY" :columns="$columns" class="card">
            <x-data-table.tabs label="Status dokumen" :tabs="[
                ['key' => 'semua', 'label' => 'Semua', 'url' => $table->statusUrl(null), 'active' => $table->activeStatus() === null, 'count' => $counts->sum()],
                ...$statuses->map(fn ($status) => [
                    'key' => $status->id, 'label' => $status->name, 'url' => $table->statusUrl($status->id),
                    'active' => $table->activeStatus() === $status->id, 'count' => $counts[$status->id] ?? 0,
                ])->all(),
            ]" />
            <div class="card-header filter-toolbar data-table-toolbar">
                <form action="{{ route('od-report.documents.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari judul..."
                        :clear-url="route('od-report.documents.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $documents->isEmpty()])>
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
                        @forelse ($documents as $document)
                            @php
                                $canEdit = $document->canBeEditedBy(auth()->user());
                            @endphp
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                        $text = match ($key) {
                                            'jenis' => $document->jenis,
                                            'badan_usaha' => $document->badan_usaha === '-' ? null : $document->badan_usaha,
                                            'catatan' => $document->catatan,
                                            default => null,
                                        };
                                        $date = match ($key) {
                                            'diajukan' => $document->submitted_at?->format('d/m/Y'),
                                            'selesai' => $document->received_at?->format('d/m/Y'),
                                            'diperbarui' => $document->updated_at?->format('d/m/Y H:i'),
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('judul')
                                            <td data-col="judul" class="dt-col-primary">
                                                <div class="dt-cell-flex">
                                                    <span class="dt-primary-text dt-truncate dt-truncate-wide" title="{{ $document->title }}">{{ $document->title }}</span>
                                                    @if ($document->hasFile())
                                                        <a href="{{ route('od-report.documents.file', $document) }}" target="_blank" title="{{ $document->file_name }}" aria-label="Buka file {{ $document->file_name }}"><i class="fas fa-paperclip" aria-hidden="true"></i></a>
                                                    @endif
                                                </div>
                                            </td>
                                            @break
                                        @case('prioritas')
                                            <td data-col="prioritas">
                                                @if ($document->prioritas)<span class="badge {{ App\Models\DocumentRequest::priorityBadgeClass($document->prioritas) }}">{{ $document->prioritas }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('diajukan')
                                        @case('selesai')
                                        @case('diperbarui')
                                            <td data-col="{{ $key }}" class="dt-num">{!! $date ? e($date) : $emptyCell !!}</td>
                                            @break
                                        @case('aktivitas')
                                            <td data-col="aktivitas" class="dt-num">{{ $document->activities_count }}</td>
                                            @break
                                        @case('status')
                                            <td data-col="status">
                                                @if ($canEdit)
                                                    <form action="{{ route('od-report.documents.status', $document) }}" method="POST" class="m-0">
                                                        @csrf
                                                        @method('PATCH')
                                                        <select name="od_document_status_id" class="custom-select custom-select-sm dt-status-select" aria-label="Status {{ $document->title }}" data-status-select>
                                                            @foreach ($statuses as $status)
                                                                <option value="{{ $status->id }}" @selected($status->id === $document->od_document_status_id)>{{ $status->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </form>
                                                @else
                                                    <span class="badge {{ $document->status->badgeClass() }}">{{ $document->status->name }}</span>
                                                @endif
                                            </td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                                <td class="text-right text-nowrap col-sticky-end">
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
                                <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada dokumen yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                <a href="{{ route('od-report.documents.index') }}" class="btn btn-default btn-sm">Tampilkan semua dokumen</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-file-signature" title="Belum ada dokumen" text="Tambah dokumen untuk mulai mencatat approval-nya." />
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-data-table.footer :items="$documents" noun="dokumen" :table="$table" />
        </x-data-table>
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
