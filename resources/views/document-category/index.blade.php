@extends('layout.main_template')

{{-- Daftar Kategori Dokumen: satu kolom satu data, kolom yang tampil dipilih pengguna (App\Support\DocumentCategoryTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Kategori Dokumen" subtitle="Jenis dokumen dan tahapannya" eyebrow="Dokumen">
            <x-slot:actions>
                <a href="{{ route('document-request.create') }}" class="btn btn-default" target="_blank"><i class="fas fa-external-link-alt"></i> Lihat form</a>
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addCategory"><i class="fas fa-plus"></i> Tambah Kategori</button>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        {{-- Pencarian, filter, urutan, dan pembagian halaman dijalankan server (App\Support\DocumentCategoryTable). --}}
        <x-data-table :name="App\Support\DocumentCategoryTable::KEY" :columns="$columns" class="card">
            <div class="card-header filter-toolbar data-table-toolbar">
                <form action="{{ route('document-category.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari kode, nama, tahap, atau PIC..."
                        :clear-url="route('document-category.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $categories->isEmpty()])>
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
                        @forelse ($categories as $category)
                            @php
                                // Sumber pemakaian harus sama dengan DocumentCategory::isInUse(): draf builder juga mengunci kategori.
                                $usage = array_filter([
                                    'dokumen' => (int) $category->documents_total,
                                    'permintaan' => (int) $category->document_requests_count,
                                    'draf builder' => (int) $category->drafts_total,
                                ]);
                                $usageText = collect($usage)->map(fn ($count, $label) => "{$count} {$label}")->implode(', ');
                                $stages = implode(' → ', $category->stageNames());
                            @endphp
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        $text = match ($key) {
                                            'nama' => $category->name,
                                            'tahapan' => $stages,
                                            'pic' => $category->picNames(),
                                            default => null,
                                        };
                                        $number = match ($key) {
                                            'jumlah_tahap' => $category->stages_count,
                                            'dokumen' => $category->documents_total,
                                            'permintaan' => $category->document_requests_count,
                                            'draf' => $category->drafts_total,
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('kode')
                                            <td data-col="kode" class="dt-col-primary">
                                                <a href="{{ route('document-category.edit', $category) }}" class="dt-primary-link dt-truncate" title="{{ $category->code }}">{{ $category->code }}</a>
                                            </td>
                                            @break
                                        @case('status')
                                            <td data-col="status">
                                                <span class="badge {{ $category->is_active ? 'badge-success' : 'badge-secondary' }}">{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                            </td>
                                            @break
                                        @case('observasi')
                                            <td data-col="observasi">
                                                @if ($category->needs_observation)<span class="badge badge-light">Observasi</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('contoh')
                                            <td data-col="contoh">
                                                @if ($category->hasExample())<span class="badge badge-light"><i class="fas fa-paperclip"></i> Ada contoh</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('jumlah_tahap')
                                        @case('dokumen')
                                        @case('permintaan')
                                        @case('draf')
                                            <td data-col="{{ $key }}" class="dt-num">{{ (int) $number }}</td>
                                            @break
                                        @case('ditambahkan')
                                            <td data-col="ditambahkan" class="dt-num">{!! $category->created_at ? e($category->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                                <td class="text-right text-nowrap col-sticky-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('document-category.request-form.edit', $category) }}" class="btn btn-default btn-xs" title="Atur kolom yang diisi pemohon">Form</a>
                                        <a href="{{ route('document-category.edit', $category) }}" class="btn btn-default btn-xs">Edit</a>
                                        <form action="{{ route('document-category.destroy', $category) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus kategori '.$category->code.'?' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-default btn-xs text-danger" @disabled($usage !== []) title="{{ $usage !== [] ? "Sudah dipakai ({$usageText}), nonaktifkan saja" : 'Hapus' }}">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada kategori yang cocok dengan pencarian atau filter ini.">
                                                <a href="{{ route('document-category.index') }}" class="btn btn-default btn-sm">Tampilkan semua kategori</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-tags" title="Belum ada kategori" text="Tambahkan kategori pertama."><button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#addCategory">Tambah Kategori</button></x-empty-state>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-data-table.footer :items="$categories" noun="kategori" :table="$table" />
        </x-data-table>

        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title">WhatsApp pengelola</h3>
                <button type="button" class="btn btn-default btn-sm ml-auto" data-toggle="modal" data-target="#addRecipient"
                    @disabled($recipients->count() >= App\Models\DocumentRequestRecipient::MAX)><i class="fas fa-plus"></i> Tambah nomor</button>
            </div>
            <div class="card-body p-0">
                <p class="small text-muted px-3 pt-3 mb-2">Pengajuan baru dikirim ke nomor yang memegang kategorinya. Nomor tanpa kategori menerima semua pengajuan.</p>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <tbody>
                            @forelse ($recipients as $recipient)
                                <tr>
                                    <td><strong>{{ $recipient->name }}</strong></td>
                                    <td>{{ App\Support\WhatsAppNumber::toLocal($recipient->whatsapp) ?? $recipient->whatsapp }}</td>
                                    <td class="small">
                                        @forelse ($recipient->categories as $recipientCategory)
                                            <span class="badge badge-light">{{ $recipientCategory->code }}</span>
                                        @empty
                                            <span class="text-muted">Semua kategori</span>
                                        @endforelse
                                    </td>
                                    <td class="text-right text-nowrap">
                                        <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#recipientCategories{{ $recipient->id }}">Kategori</button>
                                        <form action="{{ route('document-category.recipients.destroy', $recipient) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus nomor '.$recipient->name.'?' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="small text-muted">
                                        Belum ada nomor.
                                        @if ($fallbackWhatsapp)
                                            Sementara dikirim ke nomor admin OD ({{ App\Support\WhatsAppNumber::toLocal($fallbackWhatsapp) ?? $fallbackWhatsapp }}).
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<form action="{{ route('document-category.store') }}" method="POST">
    @csrf
    <div class="modal fade" id="addCategory" tabindex="-1" aria-labelledby="addCategoryLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addCategoryLabel">Tambah Kategori</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="new-code">Kode</label>
                        <input type="text" class="form-control @error('code') is-invalid @enderror" id="new-code" name="code" maxlength="30" required placeholder="Contoh: BA" value="{{ old('code') }}">
                        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group mb-0">
                        <label for="new-name">Nama</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="new-name" name="name" maxlength="100" required placeholder="Contoh: Berita Acara" value="{{ old('name') }}">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <small class="form-text text-muted">Berikutnya: atur tahapannya.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </div>
        </div>
    </div>
</form>

<form action="{{ route('document-category.recipients.store') }}" method="POST">
    @csrf
    <div class="modal fade" id="addRecipient" tabindex="-1" aria-labelledby="addRecipientLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addRecipientLabel">Tambah Nomor Pengelola</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="recipient-name">Nama</label>
                        <input type="text" class="form-control @error('recipient_name', 'recipient') is-invalid @enderror" id="recipient-name" name="recipient_name" maxlength="60" required placeholder="Contoh: Admin OD" value="{{ old('recipient_name') }}">
                        @error('recipient_name', 'recipient')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group">
                        <label for="recipient-whatsapp">Nomor WhatsApp</label>
                        <input type="tel" class="form-control @error('whatsapp', 'recipient') is-invalid @enderror" id="recipient-whatsapp" name="whatsapp" maxlength="30" required inputmode="tel" placeholder="081234567890" value="{{ old('whatsapp') }}">
                        @error('whatsapp', 'recipient')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group mb-0">
                        @include('document-category._recipient-categories', ['prefix' => 'new-recipient', 'selected' => array_map('intval', (array) old('category_ids', []))])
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

@foreach ($recipients as $recipient)
    <form action="{{ route('document-category.recipients.update', $recipient) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="modal fade" id="recipientCategories{{ $recipient->id }}" tabindex="-1" aria-labelledby="recipientCategoriesLabel{{ $recipient->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="recipientCategoriesLabel{{ $recipient->id }}">Kategori untuk {{ $recipient->name }}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        @include('document-category._recipient-categories', ['prefix' => 'recipient-'.$recipient->id, 'selected' => $recipient->categories->modelKeys()])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endforeach
@endsection

@if ($errors->recipient->isNotEmpty() || $errors->has('code') || $errors->has('name'))
    @section('footer')
    <script>
        $(function () { $(@js($errors->recipient->isNotEmpty() ? '#addRecipient' : '#addCategory')).modal('show'); });
    </script>
    @endsection
@endif
