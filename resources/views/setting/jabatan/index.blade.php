@extends('layout.main_template')

@section('content')
    @php
        $columns = $table->columns();
        $canUpdate = auth()->user()->can('Update:Jabatan');
        $canDelete = auth()->user()->can('Delete:Jabatan');
        $canSeeUsers = auth()->user()->can('viewAny', App\Models\User::class);
        $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
        $recordOf = fn ($jabatan) => json_encode([
            'id' => $jabatan->id, 'name' => $jabatan->name, 'level' => $jabatan->level, 'requires_approval' => $jabatan->requires_approval ? 1 : 0,
        ]);
    @endphp

    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Jabatan" subtitle="Jabatan karyawan di perusahaan, mengikuti DnD. Dipakai untuk sasaran dokumen dan modul serta approval line. Jabatan tidak membawa hak akses; itu diatur di Peran & Hak Akses." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    @can('Create:Jabatan')
                        <button type="button" class="btn btn-primary" data-record-add="#jabatanPanel">
                            <i class="fas fa-plus"></i> Tambah Jabatan
                        </button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash :with-errors="false" />

            <x-data-table :name="$table::KEY" :columns="$columns" class="card">
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('jabatan.index') }}" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari jabatan..." :clear-url="route('jabatan.index', request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.filter-menu :filters="$table->filters()" />
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $records->isEmpty()])>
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
                            @forelse ($records as $jabatan)
                                <tr>
                                    @foreach ($columns as $column)
                                        @switch($column['key'])
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    @if ($canUpdate)
                                                        <a href="#" class="dt-primary-link" title="{{ $jabatan->name }}" data-record-edit="#jabatanPanel" data-record="{{ $recordOf($jabatan) }}">{{ $jabatan->name }}</a>
                                                    @else
                                                        <span class="dt-primary-text" title="{{ $jabatan->name }}">{{ $jabatan->name }}</span>
                                                    @endif
                                                    @if ($jabatan->isBuiltIn())
                                                        <span class="badge badge-secondary ml-1" title="Jabatan bawaan DnD: namanya tidak bisa diganti atau dihapus">Bawaan</span>
                                                    @endif
                                                </td>
                                                @break
                                            @case('level')
                                                <td data-col="level" class="dt-num">{!! $jabatan->level !== null ? e($jabatan->level) : $emptyCell !!}</td>
                                                @break
                                            @case('approval')
                                                <td data-col="approval">{!! $jabatan->requires_approval ? '<span class="badge badge-primary">Wajib</span>' : $emptyCell !!}</td>
                                                @break
                                            @case('karyawan')
                                                <td data-col="karyawan" class="dt-num">
                                                    @if ($canSeeUsers)
                                                        <a href="{{ route('user.index', ['jabatan_id' => $jabatan->id]) }}" title="Lihat karyawan berjabatan {{ $jabatan->name }}">{{ $jabatan->users_count }}</a>
                                                    @else
                                                        {{ $jabatan->users_count }}
                                                    @endif
                                                </td>
                                                @break
                                            @default
                                                <td data-col="ditambahkan" class="dt-num">{!! $jabatan->created_at ? e($jabatan->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            @if ($canUpdate)
                                                <button type="button" class="btn btn-default btn-xs" data-record-edit="#jabatanPanel" data-record="{{ $recordOf($jabatan) }}">Edit</button>
                                            @endif
                                            @if ($canDelete && ! $jabatan->isBuiltIn())
                                                <form action="{{ route('jabatan.destroy', $jabatan) }}" method="POST" class="d-inline m-0" data-confirm="Hapus jabatan {{ $jabatan->name }}?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada jabatan yang cocok dengan pencarian atau filter ini.">
                                                <a href="{{ route('jabatan.index') }}" class="btn btn-default btn-sm">Tampilkan semua jabatan</a>
                                            </x-empty-state>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-data-table.footer :items="$records" noun="jabatan" :table="$table" />
            </x-data-table>
        </div>
    </section>

    {{-- Panel tambah/edit hanya untuk yang boleh menambah atau mengubah. --}}
    @canany(['Create:Jabatan', 'Update:Jabatan'])
    <x-record-panel id="jabatanPanel" noun="Jabatan" :store-url="route('jabatan.store')" :update-url="route('jabatan.update', '__ID__')">
        <div class="form-group">
            <label for="name">Nama Jabatan <span class="text-danger">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                value="{{ old('name') }}" placeholder="Contoh: SUPERVISOR" maxlength="100" required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="form-text text-muted">Samakan dengan nama jabatan (role) di DnD supaya sinkronisasi mencocokkannya.</small>
        </div>
        <div class="form-group">
            <label for="level">Level</label>
            <input class="form-control @error('level') is-invalid @enderror" type="number" id="level" name="level"
                value="{{ old('level') }}" placeholder="Contoh: 25" min="0" max="1000">
            @error('level')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
            <small class="form-text text-muted">Makin besar makin tinggi (STAFF 10, MANAGER 40). Dipakai untuk mengurutkan jabatan.</small>
        </div>
        <div class="form-group mb-0">
            <label for="requires_approval">Approval Line</label>
            <select class="form-control @error('requires_approval') is-invalid @enderror" id="requires_approval" name="requires_approval" data-native-select>
                <option value="0" @selected(! old('requires_approval'))>Tidak wajib</option>
                <option value="1" @selected(old('requires_approval'))>Wajib memiliki atasan (approval line)</option>
            </select>
            @error('requires_approval')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </x-record-panel>
    @endcanany
@endsection
