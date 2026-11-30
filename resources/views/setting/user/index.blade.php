@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="User" subtitle="Data karyawan, jabatan, approval line, dan akses datanya." eyebrow="Pengaturan">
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

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link {{ $archived ? '' : 'active' }}" href="{{ route('user.index', request()->except(['tab', 'page'])) }}">Semua</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $archived ? 'active' : '' }}" href="{{ route('user.index', [...request()->except('page'), 'tab' => 'arsip']) }}">Arsip</a>
                </li>
            </ul>

            <div class="card">
                <div class="card-header filter-toolbar">
                    @php($hasFilter = collect(request()->only(['search', 'area_id', 'divisi_id', 'role_id', 'position_id', 'approval_id']))->filter(fn ($v) => filled($v))->isNotEmpty())
                    <form action="{{ route('user.index') }}" method="GET" class="user-filters w-100 m-0" role="search">
                        @if (request('tab'))
                            <input type="hidden" name="tab" value="{{ request('tab') }}">
                        @endif
                        <div class="filter-group">
                            <div class="filter-group-icon"><i class="fas fa-map-marker-alt"></i></div>
                            <select name="area_id" class="custom-select select2" aria-label="Area" style="width: 100%;" onchange="this.form.submit()">
                                <option value="">Area</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}" @selected(request('area_id') == $area->id)>{{ $area->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filter-group">
                            <div class="filter-group-icon"><i class="fas fa-building"></i></div>
                            <select name="divisi_id" class="custom-select select2" aria-label="Divisi" style="width: 100%;" onchange="this.form.submit()">
                                <option value="">Divisi</option>
                                @foreach ($divisis as $divisi)
                                    <option value="{{ $divisi->id }}" @selected(request('divisi_id') == $divisi->id)>{{ $divisi->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filter-group">
                            <div class="filter-group-icon"><i class="fas fa-user-tag"></i></div>
                            <select name="role_id" class="custom-select select2" aria-label="Jabatan" style="width: 100%;" onchange="this.form.submit()">
                                <option value="">Jabatan</option>
                                @foreach ($roles as $role)
                                    <option value="{{ $role->id }}" @selected(request('role_id') == $role->id)>{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filter-group">
                            <div class="filter-group-icon"><i class="fas fa-briefcase"></i></div>
                            <select name="position_id" class="custom-select select2" aria-label="Posisi" style="width: 100%;" onchange="this.form.submit()">
                                <option value="">Posisi</option>
                                @foreach ($positions as $position)
                                    <option value="{{ $position->id }}" @selected(request('position_id') == $position->id)>{{ $position->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filter-group">
                            <div class="filter-group-icon"><i class="fas fa-user-tie"></i></div>
                            <select name="approval_id" class="custom-select select2" aria-label="Atasan" style="width: 100%;" onchange="this.form.submit()">
                                <option value="">Atasan</option>
                                @foreach ($approvers as $approver)
                                    <option value="{{ $approver->id }}" @selected(request('approval_id') == $approver->id)>{{ $approver->nama_lengkap }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="user-filters-search">
                            <x-search-field placeholder="Cari nama, username, ID, No. HP..."
                                :clear-url="route('user.index', request()->except(['search', 'page']))" />
                            @if ($hasFilter)
                                <a href="{{ route('user.index', request('tab') ? ['tab' => request('tab')] : []) }}" class="btn btn-default" title="Hapus semua filter">Reset</a>
                            @endif
                        </div>
                    </form>
                </div>

                @unless ($archived)
                    <div class="d-flex align-items-center flex-wrap gap-2 px-3 py-2 border-bottom bg-light">
                        <span class="text-muted small"><span id="selectedCount">0</span> dipilih</span>
                        <button type="button" class="btn btn-xs btn-default bulk-action" data-toggle="modal" data-target="#bulkPosition" disabled>Ubah Posisi Massal</button>
                        <button type="button" class="btn btn-xs btn-default bulk-action" data-toggle="modal" data-target="#bulkApproval" disabled>Ubah Approval Line Massal</button>
                    </div>
                @endunless

                <div class="card-body table-responsive p-0{{ $users->isEmpty() ? ' table-empty-wrap' : '' }}">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                @unless ($archived)
                                    <th style="width: 30px;"><input type="checkbox" id="checkAll"></th>
                                @endunless
                                {{-- Data yang berkaitan digabung per kolom (baris kedua kecil) supaya tabel muat di layar laptop. --}}
                                <th>Nama Lengkap</th>
                                <th>Kontak</th>
                                <th>Divisi / Area</th>
                                <th>Jabatan / Posisi</th>
                                <th>Approval Line</th>
                                <th>Terakhir Aktif</th>
                                <th style="width: 100px;" class="text-right col-sticky-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($users as $user)
                                <tr>
                                    @unless ($archived)
                                        <td><input type="checkbox" class="row-check" value="{{ $user->id }}"></td>
                                    @endunless
                                    <td>
                                        <strong>{{ $user->nama_lengkap }}</strong>
                                        <span class="d-block text-muted small">{{ $user->username }}@if ($user->employee_id) · {{ $user->employee_id }}@endif</span>
                                    </td>
                                    <td>
                                        {{ $user->no_hp ?? '-' }}
                                        @if ($user->email)
                                            <span class="d-block text-muted small">{{ $user->email }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        {{ $user->divisi->name ?? '-' }}
                                        <span class="d-block text-muted small">{{ $user->area->name ?? '-' }}</span>
                                    </td>
                                    <td>
                                        @if ($user->jabatan)
                                            <span class="badge {{ $user->jabatan->name === 'ADMIN' ? 'badge-danger' : 'badge-primary' }}">{{ $user->jabatan->name }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                        @if ($user->position)
                                            <span class="d-block text-muted small">{{ $user->position->name }}</span>
                                        @endif
                                        @if ($user->isAdmin())
                                            <span class="d-block text-muted small">Akses: {{ $user->data_access === 'selected' ? 'Badan Usaha Tertentu' : 'Semua Badan Usaha' }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $user->approval->nama_lengkap ?? '-' }}</td>
                                    <td class="text-nowrap">
                                        @if ($user->last_seen)
                                            <span class="text-sm">{{ $user->last_seen->format('d M Y H:i') }}</span>
                                        @else
                                            <span class="text-muted text-sm">Tidak aktif</span>
                                        @endif
                                    </td>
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
                                                @if (! $impersonating && auth()->user()->isNot($user) && auth()->user()->can('impersonate', $user))
                                                    <form action="{{ route('user.impersonate', $user) }}" method="POST" class="d-inline m-0"
                                                        data-confirm="{{ 'Masuk sebagai '.$user->nama_lengkap.'?' }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-default btn-xs" title="Masuk sebagai user ini"><i class="fas fa-user-secret"></i></button>
                                                    </form>
                                                @endif
                                                @can('update', $user)
                                                    <a href="{{ route('user.edit', $user) }}" class="btn btn-default btn-xs">Edit</a>
                                                @endcan
                                                @if (auth()->user()->isNot($user) && auth()->user()->can('delete', $user))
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
                                    <td colspan="{{ $archived ? 7 : 8 }}" class="text-wrap table-empty-cell">
                                        <div class="table-empty-sticky">
                                            <x-empty-state icon="fa-users" title="Tidak ada data user" text="Coba ubah filter atau tambahkan user baru." />
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <x-list-footer :items="$users" noun="user" />
            </div>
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
<style>
    .table-empty-wrap { container-type: inline-size; }
    .table-empty-wrap .table tbody td.table-empty-cell { padding: 0 !important; }
    .table-empty-sticky { position: sticky; left: 0; width: min(100%, 100vw); width: 100cqi; max-width: 100%; }
</style>
<script>
    $(function () {
        function selectedIds() {
            return $('.row-check:checked').map(function () { return this.value; }).get();
        }

        function refreshSelection() {
            const count = selectedIds().length;
            $('#selectedCount, .selected-count').text(count);
            $('.bulk-action').prop('disabled', count === 0);
        }

        $('#checkAll').on('change', function () {
            $('.row-check').prop('checked', this.checked);
            refreshSelection();
        });
        $('.row-check').on('change', refreshSelection);

        $('#bulkPositionForm, #bulkApprovalForm').on('submit', function () {
            const $form = $(this);
            $form.find('input[name="ids[]"]').remove();
            selectedIds().forEach(function (id) {
                $form.append($('<input type="hidden" name="ids[]">').val(id));
            });
        });
    });
</script>
@endsection
