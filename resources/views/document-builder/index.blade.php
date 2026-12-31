@extends('layout.main_template')

{{-- Dokumen Builder: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\DocumentDraftTable). --}}
@php
    $isLeader = auth()->user()->can('Manage:OdReport');
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Dokumen Builder" :subtitle="$isLeader ? 'Draf dokumen yang disusun tim OD' : 'Draf dokumen yang Anda susun'" eyebrow="Dokumen">
            <x-slot:actions>
                <a href="{{ route('document-builder.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Buat Dokumen</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <x-data-table :name="App\Support\DocumentDraftTable::KEY" :columns="$columns" class="card">
            <div class="card-header filter-toolbar data-table-toolbar">
                <form action="{{ route('document-builder.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari judul, nomor, departemen..."
                        :clear-url="route('document-builder.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $drafts->isEmpty()])>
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
                        @forelse ($drafts as $draft)
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                        $text = match ($key) {
                                            'nomor' => $draft->document_number,
                                            'departemen' => $draft->department,
                                            'badan_usaha' => $draft->company,
                                            'revisi' => $draft->revision,
                                            'disetujui' => $draft->approved_by,
                                            'penyusun' => $draft->user?->nama_lengkap,
                                            default => null,
                                        };
                                        $date = match ($key) {
                                            'berlaku' => $draft->effective_date?->format('d/m/Y'),
                                            'dibuat' => $draft->created_at?->format('d/m/Y H:i'),
                                            'diperbarui' => $draft->updated_at?->format('d/m/Y H:i'),
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('judul')
                                            <td data-col="judul" class="dt-col-primary">
                                                <a href="{{ route('document-builder.show', $draft) }}" class="dt-primary-link dt-truncate dt-truncate-wide" title="{{ $draft->title }}">{{ $draft->title }}</a>
                                                @unless ($draft->hasContent())<span class="badge badge-warning">Belum diisi</span>@endunless
                                            </td>
                                            @break
                                        @case('kategori')
                                            <td data-col="kategori"><span class="badge badge-light border" title="{{ $draft->category->label() }}">{{ $draft->category->code }}</span></td>
                                            @break
                                        @case('berlaku')
                                        @case('dibuat')
                                        @case('diperbarui')
                                            <td data-col="{{ $key }}" class="dt-num">{!! $date ? e($date) : $emptyCell !!}</td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                                <td class="text-right text-nowrap col-sticky-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('document-builder.edit', $draft) }}" class="btn btn-default btn-xs">Edit</a>
                                        @if ($draft->hasContent())
                                            <a href="{{ route('document-builder.word', $draft) }}" class="btn btn-default btn-xs">Word</a>
                                        @endif
                                        <form action="{{ route('document-builder.destroy', $draft) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus dokumen '.$draft->title.'?' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada dokumen yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                <a href="{{ route('document-builder.index') }}" class="btn btn-default btn-sm">Tampilkan semua dokumen</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-magic" title="Belum ada dokumen" text="Pilih kategori, isi form singkat, AI yang menyusun draf.">
                                                <a href="{{ route('document-builder.create') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Buat Dokumen</a>
                                            </x-empty-state>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-data-table.footer :items="$drafts" noun="dokumen" :table="$table" />
        </x-data-table>
    </div>
</section>
@endsection
