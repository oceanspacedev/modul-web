@extends('layout.main_template')

{{-- Daftar User: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\UserTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
    $actor = auth()->user();
@endphp

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="User" subtitle="Data karyawan, jabatan, approval line, dan peran aksesnya." eyebrow="Pengaturan">
                <x-slot:actions>
                    @can('import', App\Models\User::class)
                        <form action="{{ route('user.dnd.preview') }}" method="POST" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-default" @disabled(! $dndConfigured)
                                title="{{ $dndConfigured ? 'Ambil data karyawan terbaru dari DnD' : 'Isi DND_API_URL dan DND_API_TOKEN di .env untuk mengaktifkan' }}">
                                <i class="fas fa-sync-alt"></i> Sinkronisasi DnD
                            </button>
                        </form>
                        <div class="dropdown">
                            <button class="btn btn-default dropdown-toggle" type="button" data-toggle="dropdown">Import/Export</button>
                            <div class="dropdown-menu dropdown-menu-right">
                                <form action="{{ route('user.export') }}" method="POST" class="m-0">
                                    @csrf
                                    <button type="submit" class="dropdown-item">Export User</button>
                                </form>
                                <a class="dropdown-item" href="{{ route('user.template') }}">Download Template</a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#importExcel">Import User (Excel)</a>
                                <a class="dropdown-item" href="#" data-toggle="modal" data-target="#importJson">Import JSON (Talenta)</a>
                            </div>
                        </div>
                    @endcan
                    <a href="{{ route('user.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah User</a>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <x-data-table :name="App\Support\UserTable::KEY" :columns="$columns" class="card">
                <x-data-table.tabs :tabs="[
                    ['key' => 'semua', 'label' => 'Semua', 'icon' => 'fas fa-users', 'active' => ! $archived,
                        'url' => route('user.index', request()->except(['tab', 'page']))],
                    ['key' => 'arsip', 'label' => 'Arsip', 'icon' => 'fas fa-archive', 'active' => (bool) $archived,
                        'url' => route('user.index', [...request()->except('page'), 'tab' => 'arsip'])],
                ]" />
                <div class="card-header filter-toolbar data-table-toolbar">
                    <form action="{{ route('user.index') }}" method="GET" class="data-table-search m-0" role="search">
                        @foreach ($table->searchParams() as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <x-search-field placeholder="Cari nama, username, ID, No. HP..."
                            :clear-url="route('user.index', request()->except(['search', 'page']))" />
                    </form>
                    <div class="data-table-actions">
                        <x-data-table.filter-menu :filters="$table->filters()" />
                        <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                        <x-data-table.column-menu :columns="$columns" />
                    </div>
                </div>
                <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

                <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $users->isEmpty()])>
                    <table class="table table-hover mb-0 data-table-grid">
                        <thead>
                            <tr>
                                @unless ($archived)
                                    <th class="dt-col-select"><input type="checkbox" id="checkAll" aria-label="Pilih semua user di halaman ini"></th>
                                @endunless
                                @foreach ($columns as $column)
                                    <x-data-table.th :column="$column" />
                                @endforeach
                                <th class="text-right col-sticky-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($users as $user)
                                <tr>
                                    @unless ($archived)
                                        <td class="dt-col-select"><input type="checkbox" class="row-check" value="{{ $user->id }}" aria-label="Pilih {{ $user->nama_lengkap }}"></td>
                                    @endunless
                                    @foreach ($columns as $column)
                                        @php
                                            $key = $column['key'];
                                            // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                            $text = match ($key) {
                                                'username' => $user->username,
                                                'divisi' => $user->divisi?->name,
                                                'area' => $user->area?->name,
                                                'posisi' => $user->position?->name,
                                                'approval' => $user->approval?->nama_lengkap,
                                                // Cakupan badan usaha hanya berlaku untuk Super Admin dan Admin.
                                                'cakupan' => match (true) {
                                                    $user->isSuperAdmin() => 'Semua badan usaha',
                                                    $user->isAdmin() => $user->dataAccessAreas->pluck('name')->join(', ') ?: 'Belum dipilih',
                                                    default => null,
                                                },
                                                default => null,
                                            };
                                        @endphp
                                        @switch($key)
                                            @case('nama')
                                                <td data-col="nama" class="dt-col-primary">
                                                    @if (! $user->trashed() && $actor->can('update', $user))
                                                        <a href="{{ route('user.edit', $user) }}" class="dt-primary-link dt-truncate" title="{{ $user->nama_lengkap }}">{{ $user->nama_lengkap }}</a>
                                                    @else
                                                        <span class="dt-primary-text dt-truncate" title="{{ $user->nama_lengkap }}">{{ $user->nama_lengkap }}</span>
                                                    @endif
                                                </td>
                                                @break
                                            @case('id_karyawan')
                                                <td data-col="id_karyawan" class="dt-num">{!! filled($user->employee_id) ? e($user->employee_id) : $emptyCell !!}</td>
                                                @break
                                            @case('no_hp')
                                                <td data-col="no_hp" class="dt-num">{!! filled($user->no_hp) ? e($user->no_hp) : $emptyCell !!}</td>
                                                @break
                                            @case('email')
                                                <td data-col="email">
                                                    @if (filled($user->email))
                                                        <a href="mailto:{{ $user->email }}" class="dt-truncate" title="{{ $user->email }}">{{ $user->email }}</a>
                                                    @else{!! $emptyCell !!}@endif
                                                </td>
                                                @break
                                            @case('jabatan')
                                                <td data-col="jabatan">
                                                    @if ($user->jabatan)
                                                        <span class="badge badge-secondary">{{ $user->jabatan->name }}</span>
                                                    @else{!! $emptyCell !!}@endif
                                                </td>
                                                @break
                                            @case('peran')
                                                <td data-col="peran">
                                                    @forelse ($user->roles as $role)
                                                        <span class="badge {{ $role->isAdminRole() ? 'badge-danger' : 'badge-primary' }}">{{ $role->name }}</span>
                                                    @empty{!! $emptyCell !!}@endforelse
                                                </td>
                                                @break
                                            @case('terakhir_aktif')
                                                <td data-col="terakhir_aktif" class="dt-num">
                                                    @if ($user->last_seen){{ $user->last_seen->format('d/m/Y H:i') }}@else<span class="dt-empty">Tidak aktif</span>@endif
                                                </td>
                                                @break
                                            @case('ditambahkan')
                                                <td data-col="ditambahkan" class="dt-num">{!! $user->created_at ? e($user->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                                @break
                                            @default
                                                <td data-col="{{ $key }}">
                                                    @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                                </td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-right text-nowrap col-sticky-end">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            @if ($user->trashed())
                                                @can('restore', $user)
                                                    <form action="{{ route('user.restore', $user) }}" method="POST" class="d-inline m-0"
                                                        data-confirm="{{ 'Mengaktifkan kembali user '.$user->nama_lengkap.'?' }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="btn btn-default btn-xs">Aktifkan</button>
                                                    </form>
                                                @endcan
                                            @else
                                                @if (! $impersonating && $actor->isNot($user) && $actor->can('impersonate', $user))
                                                    <form action="{{ route('user.impersonate', $user) }}" method="POST" class="d-inline m-0"
                                                        data-confirm="{{ 'Masuk sebagai '.$user->nama_lengkap.'?' }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-default btn-xs" title="Masuk sebagai user ini" aria-label="Masuk sebagai {{ $user->nama_lengkap }}"><i class="fas fa-user-secret"></i></button>
                                                    </form>
                                                @endif
                                                @can('update', $user)
                                                    <a href="{{ route('user.edit', $user) }}" class="btn btn-default btn-xs">Edit</a>
                                                @endcan
                                                @if ($actor->isNot($user) && $actor->can('delete', $user))
                                                    <form action="{{ route('user.destroy', $user) }}" method="POST" class="d-inline m-0"
                                                        data-confirm="{{ 'Arsipkan user '.$user->nama_lengkap.'?' }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-default btn-xs text-danger">Arsipkan</button>
                                                    </form>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($columns) + ($archived ? 1 : 2) }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            @if ($table->isNarrowed())
                                                <x-empty-state icon="fa-search" title="Tidak ada user yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                    <a href="{{ route('user.index', $archived ? ['tab' => 'arsip'] : []) }}" class="btn btn-default btn-sm">Tampilkan semua user</a>
                                                </x-empty-state>
                                            @elseif ($archived)
                                                <x-empty-state icon="fa-archive" title="Belum ada user yang diarsipkan" text="User yang diarsipkan muncul di sini dan bisa diaktifkan kembali." />
                                            @else
                                                <x-empty-state icon="fa-users" title="Tidak ada data user" text="Tambahkan user baru atau ambil dari DnD." />
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @unless ($archived)
                    {{-- Muncul begitu ada user yang dipilih. --}}
                    <div class="dt-selection" id="userSelection" hidden>
                        <span class="dt-selection-count"><span id="selectedCount">0</span> user dipilih</span>
                        <button type="button" class="btn btn-default btn-sm bulk-action" data-toggle="modal" data-target="#bulkPosition" disabled>
                            <i class="fas fa-briefcase" aria-hidden="true"></i> Ubah Posisi Massal
                        </button>
                        <button type="button" class="btn btn-default btn-sm bulk-action" data-toggle="modal" data-target="#bulkApproval" disabled>
                            <i class="fas fa-user-tie" aria-hidden="true"></i> Ubah Approval Line Massal
                        </button>
                        <button type="button" class="btn btn-link btn-sm text-muted" id="clearSelection">Batal pilih</button>
                    </div>
                @endunless

                <x-data-table.footer :items="$users" noun="user" :table="$table" />
            </x-data-table>
        </div>
    </section>

    {{-- Aksi massal --}}
    <form action="{{ route('user.bulk') }}" method="POST" id="bulkPositionForm">
        @csrf
        <input type="hidden" name="action" value="position">
        <div class="modal fade" id="bulkPosition" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Ubah Posisi Massal</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">Posisi baru diterapkan ke <strong class="selected-count">0</strong> user yang dipilih.</p>
                        <label for="bulk_position_id">Posisi</label>
                        <select class="form-control select2" id="bulk_position_id" name="position_id" style="width: 100%;" required>
                            <option value="">-- Pilih Posisi --</option>
                            @foreach ($positions as $position)
                                <option value="{{ $position->id }}">{{ $position->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Terapkan</button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <form action="{{ route('user.bulk') }}" method="POST" id="bulkApprovalForm">
        @csrf
        <input type="hidden" name="action" value="approval">
        <div class="modal fade" id="bulkApproval" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Ubah Approval Line Massal</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">Atasan baru diterapkan ke <strong class="selected-count">0</strong> user yang dipilih. User yang akan membentuk siklus approval dilewati.</p>
                        <label for="bulk_approval_id">Approval Line</label>
                        <select class="form-control select2" id="bulk_approval_id" name="approval_id" style="width: 100%;" required>
                            <option value="">-- Pilih Atasan --</option>
                            @foreach ($bulkApprovers as $approver)
                                <option value="{{ $approver->id }}">{{ $approver->nama_lengkap }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Terapkan</button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    @can('import', App\Models\User::class)
        <form action="{{ route('user.import') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal fade" id="importExcel" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Import User (Excel)</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                        </div>
                        <div class="modal-body">
                            <x-file-dropzone name="file" id="importUserExcelFile" :extensions="['xlsx', 'xls', 'csv']" :max-mb="10" compact required :error-key="false" />
                            <small class="form-text text-muted">Gunakan kolom dari Download Template. User dicocokkan lewat id_karyawan lalu username; area, divisi, dan posisi baru dibuat otomatis. Password kosong untuk user baru memakai password default.</small>
                            <small class="form-text text-muted">File export karyawan dari Talenta juga bisa diunggah apa adanya: Employee ID, Full Name, Job Level (jabatan), Branch Name (area), Organization (divisi), Job Position (posisi), Mobile Phone, Email, dan Approval Line dibaca; karyawan yang sudah resign dilewati.</small>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Import</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <form action="{{ route('user.import-json') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal fade" id="importJson" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Import User dari File JSON (Talenta)</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">&times;</button>
                        </div>
                        <div class="modal-body">
                            <x-file-dropzone name="file" id="importUserJsonFile" :extensions="['json', 'txt']" :max-mb="12" compact required :error-key="false" />
                            <small class="form-text text-muted">User yang sudah ada hanya diperbarui email dan No. HP-nya. User baru mengikuti pola karyawan dengan posisi yang sama; bila belum ada, organization menjadi Divisi, title menjadi Posisi, dan jabatannya STAFF. User baru mendapat password acak dan login lewat OTP WhatsApp.</small>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Import JSON</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    @endcan
@endsection

@section('footer')
@unless ($archived)
<script>
    // Pilih user untuk aksi massal. Bar aksinya muncul begitu ada yang dipilih.
    $(function () {
        const $rows = $('.row-check');
        const $all = $('#checkAll');

        function selectedIds() {
            return $rows.filter(':checked').map(function () { return this.value; }).get();
        }

        function refreshSelection() {
            const count = selectedIds().length;
            $('#selectedCount, .selected-count').text(count);
            $('.bulk-action').prop('disabled', count === 0);
            $('#userSelection').prop('hidden', count === 0);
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
            $all.trigger('focus');
        });

        $('#bulkPositionForm, #bulkApprovalForm').on('submit', function () {
            const $form = $(this);
            $form.find('input[name="ids[]"]').remove();
            selectedIds().forEach(function (id) {
                $form.append($('<input type="hidden" name="ids[]">').val(id));
            });
        });

        // Browser bisa memulihkan centang saat halaman dibuka lagi lewat tombol kembali.
        refreshSelection();
    });
</script>
@endunless
@endsection
