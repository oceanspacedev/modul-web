@extends('layout.main_template')

{{-- Daftar Aplikasi yang memakai video dari sini (App\Models\Application); kolom yang tampil dipilih pengguna. --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
    $record = fn ($application) => json_encode([
        'id' => $application->id,
        'name' => $application->name,
        'code' => $application->code,
        'url' => $application->url,
        'is_active' => (int) $application->is_active,
    ]);
@endphp

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Aplikasi" subtitle="Aplikasi yang memakai video dari sini, masing-masing dengan halaman videonya sendiri." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    @can('Create:Application')
                        <button type="button" class="btn btn-primary" data-record-add="#applicationPanel">
                            <i class="fas fa-plus"></i> Tambah Aplikasi
                        </button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash :with-errors="false" />

            <x-data-table :name="App\Support\ApplicationTable::KEY" :columns="$columns" class="card">
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('application.index') }}" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari nama, kode, atau domain..."
                            :clear-url="route('application.index', request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.filter-menu :filters="$table->filters()" />
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $applications->isEmpty()])>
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
                            @forelse ($applications as $application)
                                <tr>
                                    @foreach ($columns as $column)
                                        @switch($column['key'])
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    @can('Update:Application')
                                                        <a href="#" class="dt-primary-link dt-truncate" title="{{ $application->name }}" data-record-edit="#applicationPanel" data-record="{{ $record($application) }}">{{ $application->name }}</a>
                                                    @else
                                                        <span class="dt-primary-text dt-truncate" title="{{ $application->name }}">{{ $application->name }}</span>
                                                    @endcan
                                                </td>
                                                @break
                                            @case('kode')
                                                <td data-col="kode"><code>{{ $application->code }}</code></td>
                                                @break
                                            @case('domain')
                                                <td data-col="domain">
                                                    @if ($application->url)
                                                        <a href="{{ $application->url }}" class="dt-truncate" target="_blank" rel="noopener" title="{{ $application->url }}">{{ preg_replace('#^https?://#', '', $application->url) }}</a>
                                                    @else
                                                        {!! $emptyCell !!}
                                                    @endif
                                                </td>
                                                @break
                                            @case('video')
                                                <td data-col="video" class="dt-num">{{ $application->videos_count }}</td>
                                                @break
                                            @case('status')
                                                <td data-col="status">
                                                    <span @class(['badge', 'badge-success' => $application->is_active, 'badge-secondary' => ! $application->is_active])>{{ $application->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                                </td>
                                                @break
                                            @case('ditambahkan')
                                                <td data-col="ditambahkan" class="dt-num">{!! $application->created_at ? e($application->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                                @break
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            @if ($application->is_active)
                                                <a href="{{ $application->guideUrl() }}" class="btn btn-default btn-xs" target="_blank" rel="noopener" title="Alamat halaman ini yang dipasang sebagai link di {{ $application->name }}">Halaman Video</a>
                                            @endif
                                            @can('Update:Application')
                                                <button type="button" class="btn btn-default btn-xs" data-record-edit="#applicationPanel" data-record="{{ $record($application) }}">Edit</button>
                                            @endcan
                                            @can('Delete:Application')
                                                <form action="{{ route('application.destroy', $application) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus aplikasi '.$application->name.'?' }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            @if ($table->isNarrowed())
                                                <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada aplikasi yang cocok dengan pencarian atau filter ini.">
                                                    <a href="{{ route('application.index') }}" class="btn btn-default btn-sm">Tampilkan semua aplikasi</a>
                                                </x-empty-state>
                                            @else
                                                <x-empty-state icon="fa-th-large" title="Belum ada aplikasi" text="Tambahkan aplikasi yang akan memakai video dari sini.">@can('Create:Application')<button type="button" class="btn btn-primary btn-sm" data-record-add="#applicationPanel">Tambah Aplikasi</button>@endcan</x-empty-state>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-data-table.footer :items="$applications" noun="aplikasi" :table="$table" />
            </x-data-table>
        </div>
    </section>

    @canany(['Create:Application', 'Update:Application'])
    <x-record-panel id="applicationPanel" noun="Aplikasi" :store-url="route('application.store')" :update-url="route('application.update', '__ID__')">
        <div class="form-group">
            <label for="name">Nama Aplikasi <span class="text-danger">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                value="{{ old('name') }}" placeholder="Contoh: Helpdesk" maxlength="100" required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="form-group">
            <label for="code">Kode</label>
            <input class="form-control @error('code') is-invalid @enderror" type="text" id="code" name="code"
                value="{{ old('code') }}" placeholder="Contoh: helpdesk" maxlength="40" autocapitalize="none" spellcheck="false" @readonly(old('_record_id'))>
            @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="form-text text-muted">Penghubung ke aplikasinya, tidak bisa diganti setelah disimpan. Kosongkan untuk dibuat dari nama.</small>
        </div>
        <div class="form-group">
            <label for="url">Domain</label>
            <input class="form-control @error('url') is-invalid @enderror" type="text" id="url" name="url" inputmode="url"
                value="{{ old('url') }}" placeholder="Contoh: helpdesk.perusahaan.com" maxlength="255" autocapitalize="none" spellcheck="false">
            @error('url')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="form-text text-muted">Untuk tombol kembali ke aplikasinya. Kosongkan untuk aplikasi HP.</small>
        </div>
        <div class="form-group mb-0">
            <label for="is_active">Status</label>
            <select class="form-control @error('is_active') is-invalid @enderror" id="is_active" name="is_active" data-native-select>
                <option value="1" @selected(old('is_active', '1') === '1')>Aktif</option>
                <option value="0" @selected(old('is_active') === '0')>Nonaktif, videonya tidak ditampilkan di aplikasi itu</option>
            </select>
            @error('is_active')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </x-record-panel>
    @endcanany
<style>
    .table-empty-wrap { container-type: inline-size; }
    .table-empty-wrap .table tbody td.table-empty-cell { padding: 0 !important; }
    .table-empty-sticky { position: sticky; left: 0; width: min(100%, 100vw); width: 100cqi; max-width: 100%; }
</style>
@endsection

@section('footer')
<script>
    // Kode hanya diisi saat menambah.
    $(document).on('click', '[data-record-add="#applicationPanel"], [data-record-edit="#applicationPanel"]', function () {
        document.getElementById('code').readOnly = this.hasAttribute('data-record-edit');
    });
</script>
@endsection
