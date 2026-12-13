@extends('layout.main_template')

@section('content')
    @php
        $actor = auth()->user();
        $columns = $table->columns();
        $canCreate = $actor->can('create', App\Models\Role::class);
        // Kotak centang hanya ada bila ada peran di halaman ini yang memang boleh dihapus.
        $deletable = $roles->filter(fn ($role) => ! $role->isSystem() && $actor->can('delete', $role))->pluck('id')->flip();
    @endphp

    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Peran & Hak Akses" subtitle="Peran menentukan apa yang boleh dilakukan pengguna di aplikasi ini. Peran bukan jabatan karyawan: satu pengguna boleh memegang beberapa peran, dan hak aksesnya digabung." eyebrow="Pengaturan">
                <x-slot:actions>
                    @if ($canCreate)
                        <a href="{{ route('roles.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah Peran</a>
                    @endif
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <x-data-table :name="$table::KEY" :columns="$columns" class="card">
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('roles.index') }}" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari peran..." :clear-url="route('roles.index', request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.filter-menu :filters="$table->filters()" />
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $roles->isEmpty()])>
                    <table class="table table-hover mb-0 data-table-grid">
                        <thead>
                            <tr>
                                @if ($deletable->isNotEmpty())
                                    <th class="dt-col-select"><input type="checkbox" id="checkAll" aria-label="Pilih semua peran yang bisa dihapus di halaman ini"></th>
                                @endif
                                @foreach ($columns as $column)
                                    <x-data-table.th :column="$column" />
                                @endforeach
                                <th class="text-right col-sticky-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($roles as $role)
                                <tr>
                                    @if ($deletable->isNotEmpty())
                                        <td class="dt-col-select">
                                            @if ($deletable->has($role->id))
                                                <input type="checkbox" class="row-check" value="{{ $role->id }}" aria-label="Pilih peran {{ $role->name }}">
                                            @endif
                                        </td>
                                    @endif
                                    @foreach ($columns as $column)
                                        @switch($column['key'])
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    <a href="{{ route('roles.show', $role) }}" class="dt-primary-link" title="{{ $role->name }}">{{ $role->name }}</a>
                                                    @if ($role->isSystem())
                                                        <span class="badge badge-secondary ml-1" title="Dipakai langsung oleh aplikasi: tidak bisa diganti nama atau dihapus">Sistem</span>
                                                    @endif
                                                    @if ($role->description())
                                                        <span class="d-block text-muted small text-wrap role-description">{{ $role->description() }}</span>
                                                    @endif
                                                </td>
                                                @break
                                            @case('hak_akses')
                                                <td data-col="hak_akses" class="dt-num">
                                                    @if ($role->isSuperAdmin())
                                                        <span class="badge badge-success">Semua</span>
                                                    @else
                                                        <span class="badge badge-primary">{{ $role->permissions_count }}</span>
                                                        <span class="text-muted small">dari {{ $totalPermissions }}</span>
                                                    @endif
                                                </td>
                                                @break
                                            @case('pengguna')
                                                <td data-col="pengguna" class="dt-num">
                                                    @can('viewAny', App\Models\User::class)
                                                        <a href="{{ route('user.index', ['role_id' => $role->id]) }}" title="Lihat pengguna berperan {{ $role->name }}">{{ $role->users_count }}</a>
                                                    @else
                                                        {{ $role->users_count }}
                                                    @endcan
                                                </td>
                                                @break
                                            @case('diperbarui')
                                                <td data-col="diperbarui" class="dt-num">{{ $role->updated_at?->format('d/m/Y H:i') ?? '–' }}</td>
                                                @break
                                            @default
                                                <td data-col="ditambahkan" class="dt-num">{{ $role->created_at?->format('d/m/Y H:i') ?? '–' }}</td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('roles.show', $role) }}" class="btn btn-default btn-xs">Lihat</a>
                                            @if (! $role->isSuperAdmin() && $actor->can('update', $role))
                                                <a href="{{ route('roles.edit', $role) }}" class="btn btn-default btn-xs">Edit</a>
                                            @endif
                                            @if ($canCreate && ! $role->isSuperAdmin())
                                                <a href="{{ route('roles.create', ['dari' => $role->id]) }}" class="btn btn-default btn-xs" title="Buat peran baru dengan hak akses yang sama">Duplikat</a>
                                            @endif
                                            @if (! $role->isSystem() && $actor->can('delete', $role))
                                                <form action="{{ route('roles.destroy', $role) }}" method="POST" class="d-inline m-0" data-confirm="Hapus peran {{ $role->name }}?">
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
                                    <td colspan="{{ count($columns) + 2 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            <x-empty-state icon="fa-search" title="Tidak ada hasil" text="Tidak ada peran yang cocok dengan pencarian atau filter ini.">
                                                <a href="{{ route('roles.index') }}" class="btn btn-default btn-sm">Tampilkan semua peran</a>
                                            </x-empty-state>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($deletable->isNotEmpty())
                    {{-- Muncul begitu ada peran yang dipilih. --}}
                    <form action="{{ route('roles.bulk-destroy') }}" method="POST" class="dt-selection m-0" id="roleSelection" hidden
                        data-confirm="Hapus peran yang dipilih? Peran yang masih dipegang pengguna dilewati.">
                        @csrf
                        <span class="dt-selection-count"><span id="selectedCount">0</span> peran dipilih</span>
                        <button type="submit" class="btn btn-default btn-sm text-danger bulk-action" disabled>
                            <i class="fas fa-trash" aria-hidden="true"></i> Hapus yang Dipilih
                        </button>
                        <button type="button" class="btn btn-link btn-sm text-muted" id="clearSelection">Batal pilih</button>
                    </form>
                @endif

                <x-data-table.footer :items="$roles" noun="peran" :table="$table" />
            </x-data-table>
        </div>
    </section>
@endsection

@section('footer')
<script>
    // Pilih peran untuk dihapus sekaligus. Bar aksinya muncul begitu ada yang dipilih.
    $(function () {
        const $rows = $('.row-check');
        const $all = $('#checkAll');
        const $form = $('#roleSelection');

        function selectedIds() {
            return $rows.filter(':checked').map(function () { return this.value; }).get();
        }

        function refreshSelection() {
            const count = selectedIds().length;
            $('#selectedCount').text(count);
            $form.prop('hidden', count === 0).find('.bulk-action').prop('disabled', count === 0);
            $all.prop({ checked: count > 0 && count === $rows.length, indeterminate: count > 0 && count < $rows.length });
            $rows.each(function () {
                $(this).closest('tr').toggleClass('is-selected', this.checked);
            });
        }

        $all.on('change', function () {
            $rows.prop('checked', this.checked);
            refreshSelection();
        });
        $rows.on('change', refreshSelection);
        $('#clearSelection').on('click', function () {
            $rows.prop('checked', false);
            refreshSelection();
        });
        $form.on('submit', function () {
            $form.find('input[name="ids[]"]').remove();
            selectedIds().forEach(function (id) {
                $form.append($('<input type="hidden" name="ids[]">').val(id));
            });
        });

        refreshSelection();
    });
</script>
@endsection
