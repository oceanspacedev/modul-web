@extends('layout.main_template')
@use('App\Support\Access\PermissionCatalog')
@use('App\Models\Role')

@section('content')
    @php
        $actor = auth()->user();
        $has = collect($granted)->flip();
        $columns = $table->columns();
        $canAssign = $actor->can('assign', $role);
        $canEdit = ! $role->isSuperAdmin() && $actor->can('update', $role);
        $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
        $lists = [
            PermissionCatalog::TAB_PAGES => PermissionCatalog::pages(),
            PermissionCatalog::TAB_CUSTOM => PermissionCatalog::custom(),
        ];
    @endphp

    <section class="content-header">
        <div class="container-fluid">
            <x-page-header :title="$role->name" :subtitle="$role->description() ?? 'Peran akses buatan. Hak aksesnya berlaku untuk setiap pengguna yang memegang peran ini.'" eyebrow="Pengaturan / Peran & Hak Akses">
                <x-slot:actions>
                    <a href="{{ route('roles.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                    @if (! $role->isSuperAdmin() && $actor->can('create', Role::class))
                        <a href="{{ route('roles.create', ['dari' => $role->id]) }}" class="btn btn-default"><i class="fas fa-copy"></i> Duplikat</a>
                    @endif
                    @if ($canEdit)
                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-primary"><i class="fas fa-pen"></i> Edit Hak Akses</a>
                    @endif
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <div class="row">
                <div class="col-md-4 col-12 mb-3">
                    <div class="stat-tile">
                        <div>
                            <p class="stat-tile-label">Jenis</p>
                            <p class="stat-tile-value">{{ $role->isSystem() ? 'Peran sistem' : 'Peran buatan' }}</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-12 mb-3">
                    <div class="stat-tile">
                        <div>
                            <p class="stat-tile-label">Hak Akses</p>
                            <p class="stat-tile-value">{{ $role->isSuperAdmin() ? 'Semua' : count($granted).' dari '.$totalPermissions }}</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 col-12 mb-3">
                    <div class="stat-tile">
                        <div>
                            <p class="stat-tile-label">Pengguna</p>
                            <p class="stat-tile-value">{{ $members->total() }}</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- HAK AKSES (hanya baca) --}}
            <div class="card">
                <div class="card-header">
                    <div class="min-w-0">
                        <h3 class="card-title">Hak Akses</h3>
                        <p class="section-subtitle">
                            @if ($role->isSuperAdmin())
                                Super Admin melewati semua pengecekan hak akses, termasuk hak akses yang ditambahkan kemudian, serta Pengaturan AI, Pengaturan Helpdesk, impor dan sinkronisasi pengguna.
                            @else
                                Yang boleh dilakukan pemegang peran ini. Bagian tanpa centang tidak bisa diaksesnya lewat peran ini.
                            @endif
                        </p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        @foreach (PermissionCatalog::resources() as $resource)
                            @php
                                $owned = collect($resource['permissions'])->filter(fn ($label, $permission) => $has->has($permission));
                            @endphp
                            <div class="col-lg-6 mb-3">
                                <div @class(['perm-section h-100', 'is-empty' => $owned->isEmpty()])>
                                    <div class="perm-section-head">
                                        <div class="min-w-0">
                                            <strong><i class="{{ $resource['icon'] }} text-muted mr-1" aria-hidden="true"></i> {{ $resource['label'] }}</strong>
                                            <span class="text-muted small ml-1">{{ $owned->count() }}/{{ count($resource['permissions']) }}</span>
                                        </div>
                                    </div>
                                    @forelse ($owned as $label)
                                        <div class="perm-granted"><i class="fas fa-check text-success" aria-hidden="true"></i> {{ $label }}</div>
                                    @empty
                                        <div class="text-muted small">Tidak ada akses.</div>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                        @foreach ($lists as $tab => $permissions)
                            @php
                                $owned = collect($permissions)->filter(fn ($meta, $permission) => $has->has($permission));
                            @endphp
                            <div class="col-lg-6 mb-3">
                                <div @class(['perm-section h-100', 'is-empty' => $owned->isEmpty()])>
                                    <div class="perm-section-head">
                                        <div class="min-w-0">
                                            <strong><i class="{{ PermissionCatalog::TABS[$tab]['icon'] }} text-muted mr-1" aria-hidden="true"></i> {{ PermissionCatalog::TABS[$tab]['label'] }}</strong>
                                            <span class="text-muted small ml-1">{{ $owned->count() }}/{{ count($permissions) }}</span>
                                        </div>
                                    </div>
                                    @forelse ($owned as $meta)
                                        <div class="perm-granted"><i class="fas fa-check text-success" aria-hidden="true"></i> {{ $meta['label'] }}</div>
                                    @empty
                                        <div class="text-muted small">Tidak ada akses.</div>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- PENGGUNA YANG MEMEGANG PERAN INI --}}
            <x-data-table :name="$table::KEY" :columns="$columns" class="card" id="anggota">
                <div class="card-header">
                    <div class="min-w-0">
                        <h3 class="card-title">Pengguna dengan Peran Ini</h3>
                        <p class="section-subtitle">
                            @if ($role->name === Role::USER)
                                Peran dasar: setiap karyawan baru otomatis masuk ke sini.
                            @elseif ($role->isAdminRole())
                                Hanya Super Admin yang dapat menambah atau mengeluarkan pengguna dari peran ini.
                            @else
                                Peran juga bisa dipilih dari form pengguna.
                            @endif
                        </p>
                    </div>
                </div>
                @if ($canAssign)
                    <div class="card-body border-bottom">
                        <form action="{{ route('roles.members.store', $role) }}" method="POST" class="role-member-add m-0"
                            @if ($role->isSuperAdmin()) data-confirm="Jadikan pengguna ini Super Admin? Ia akan memiliki semua hak akses dan melihat seluruh badan usaha." @endif>
                            @csrf
                            <label for="memberUser" class="sr-only">Pengguna</label>
                            <select id="memberUser" name="user_id" class="form-control @error('user_id') is-invalid @enderror" data-native-select required
                                data-search-url="{{ route('roles.members.search', $role) }}"></select>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-user-plus"></i> Tambah Pengguna</button>
                        </form>
                        <x-field-error name="user_id" />
                    </div>
                @endif
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('roles.show', $role) }}#anggota" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari pengguna..." :clear-url="route('roles.show', [$role] + request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $members->isEmpty()])>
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
                            @forelse ($members as $member)
                                <tr>
                                    @foreach ($columns as $column)
                                        @switch($column['key'])
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    @can('update', $member)
                                                        <a href="{{ route('user.edit', $member) }}" class="dt-primary-link dt-truncate" title="{{ $member->nama_lengkap }}">{{ $member->nama_lengkap }}</a>
                                                    @else
                                                        <span class="dt-primary-text dt-truncate" title="{{ $member->nama_lengkap }}">{{ $member->nama_lengkap }}</span>
                                                    @endcan
                                                </td>
                                                @break
                                            @case('username')
                                                <td data-col="username"><span class="dt-truncate" title="{{ $member->username }}">{{ $member->username }}</span></td>
                                                @break
                                            @case('divisi')
                                                <td data-col="divisi">{!! $member->divisi ? e($member->divisi->name) : $emptyCell !!}</td>
                                                @break
                                            @case('jabatan')
                                                <td data-col="jabatan">
                                                    @if ($member->jabatan)<span class="badge badge-secondary">{{ $member->jabatan->name }}</span>@else{!! $emptyCell !!}@endif
                                                </td>
                                                @break
                                            @default
                                                <td data-col="peran_lain">
                                                    @forelse ($member->roles->reject(fn ($held) => $held->is($role)) as $held)
                                                        <span class="badge {{ $held->isAdminRole() ? 'badge-danger' : 'badge-primary' }}">{{ $held->name }}</span>
                                                    @empty{!! $emptyCell !!}@endforelse
                                                </td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        @if ($canAssign && $actor->can('update', $member))
                                            <form action="{{ route('roles.members.destroy', [$role, $member]) }}" method="POST" class="d-inline m-0"
                                                data-confirm="Keluarkan {{ $member->nama_lengkap }} dari peran {{ $role->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Keluarkan</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            @if ($table->isNarrowed())
                                                <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada pengguna berperan ini yang cocok dengan pencarian.">
                                                    <a href="{{ route('roles.show', $role) }}#anggota" class="btn btn-default btn-sm">Tampilkan semua</a>
                                                </x-empty-state>
                                            @else
                                                <x-empty-state icon="fa-users" title="Belum ada pengguna" text="Belum ada pengguna yang memegang peran ini." />
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-data-table.footer :items="$members" noun="pengguna" :table="$table" />
            </x-data-table>

            @if (! $role->isSystem() && $actor->can('delete', $role))
                <div class="d-flex justify-content-end mb-0">
                    <form action="{{ route('roles.destroy', $role) }}" method="POST" class="m-0" data-confirm="Hapus peran {{ $role->name }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-default text-danger"><i class="fas fa-trash"></i> Hapus Peran</button>
                    </form>
                </div>
            @endif
        </div>
    </section>
@endsection

@section('footer')
@if ($canAssign)
<script>
    // Kotak cari pengguna yang belum memegang peran ini (dicari di server, karyawannya bisa ribuan).
    $(function () {
        const $select = $('#memberUser');

        $select.select2({
            width: '100%',
            placeholder: 'Cari nama, username, atau ID karyawan...',
            minimumInputLength: 2,
            language: {
                inputTooShort: () => 'Ketik minimal 2 huruf',
                noResults: () => 'Tidak ada pengguna yang cocok',
                searching: () => 'Mencari...',
            },
            ajax: {
                url: $select.data('search-url'),
                dataType: 'json',
                delay: 250,
                data: (params) => ({ q: params.term }),
            },
        });
    });
</script>
@endif
@endsection
