@use('App\Models\Role')
@php
    $isEdit = $user->exists;
    $selectedJabatanId = (string) old('jabatan_id', $user->jabatan_id);
    $selectedApprovalId = (string) old('approval_id', $isEdit ? $user->approval_id : ($approvalLocked ? auth()->id() : ''));
    $isSuperAdminRecord = $isEdit && $user->isSuperAdmin();
    // Pengguna baru: peran dasar sudah terpilih, sama dengan yang ia dapat bila kolom ini tidak diubah.
    $selectedRoleIds = collect(old('roles', $isEdit ? $user->roles->pluck('id')->all() : $roles->where('name', Role::USER)->pluck('id')->all()))
        ->map(fn ($id) => (string) $id)->all();
    $dataAccessAreaIds = collect(old('data_access_areas', $isEdit ? $user->dataAccessAreas->pluck('id')->all() : []))->map(fn ($id) => (string) $id)->all();
    $directPermissions = $isEdit ? $user->getDirectPermissions()->pluck('name') : collect();
@endphp

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Identitas Pengguna</h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="form-group col-lg-6">
                <label for="employee_id">ID Karyawan</label>
                <input type="text" class="form-control @error('employee_id') is-invalid @enderror" id="employee_id" name="employee_id" maxlength="255"
                    value="{{ old('employee_id', $user->employee_id) }}" placeholder="Contoh: 25.02.001">
                <x-field-error name="employee_id" />
            </div>
            <div class="form-group col-lg-6">
                <label for="nama_lengkap">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text" class="form-control @error('nama_lengkap') is-invalid @enderror" id="nama_lengkap" name="nama_lengkap" maxlength="255" required
                    value="{{ old('nama_lengkap', $user->nama_lengkap) }}">
                <x-field-error name="nama_lengkap" />
            </div>
            <div class="form-group col-lg-6">
                <label for="no_hp">No. HP</label>
                <input type="tel" class="form-control @error('no_hp') is-invalid @enderror" id="no_hp" name="no_hp" maxlength="20" placeholder="Contoh: 081234567890"
                    value="{{ old('no_hp', $user->no_hp) }}" @disabled(! $canChangePhone)>
                <x-field-error name="no_hp" />
                <small class="form-text text-muted">Dipakai sebagai nomor kontak sekaligus login WhatsApp melalui OTP.@unless ($canChangePhone) Hanya admin yang dapat mengubah No. HP.@endunless</small>
            </div>
            <div class="form-group col-lg-6">
                <label for="email">Email</label>
                <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" maxlength="255"
                    value="{{ old('email', $user->email) }}" placeholder="contoh@email.com">
                <x-field-error name="email" />
            </div>
            <div class="form-group col-lg-6">
                <label for="area_id">Area <span class="text-danger">*</span></label>
                <select class="form-control select2 @error('area_id') is-invalid @enderror" id="area_id" name="area_id" style="width: 100%;" required>
                    <option value="">-- Pilih Area --</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected((string) old('area_id', $user->area_id) === (string) $area->id)>{{ $area->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="area_id" />
            </div>
            <div class="form-group col-lg-6">
                <label for="divisi_id">Divisi <span class="text-danger">*</span></label>
                <select class="form-control select2 @error('divisi_id') is-invalid @enderror" id="divisi_id" name="divisi_id" style="width: 100%;" required>
                    <option value="">-- Pilih Divisi --</option>
                    @foreach ($divisis as $divisi)
                        <option value="{{ $divisi->id }}" @selected((string) old('divisi_id', $user->divisi_id) === (string) $divisi->id)>{{ $divisi->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="divisi_id" />
                <small class="form-text text-muted">Divisi tidak harus sama dengan Area karyawan.</small>
            </div>
            <div class="form-group col-lg-6">
                <label for="jabatan_id">Jabatan <span class="text-danger">*</span></label>
                <select class="form-control select2 @error('jabatan_id') is-invalid @enderror" id="jabatan_id" name="jabatan_id" style="width: 100%;" required>
                    <option value="">-- Pilih Jabatan --</option>
                    @foreach ($jabatans as $jabatan)
                        <option value="{{ $jabatan->id }}" data-requires-approval="{{ $jabatan->requires_approval ? 1 : 0 }}"
                            @selected($selectedJabatanId === (string) $jabatan->id)>{{ $jabatan->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="jabatan_id" />
                <small class="form-text text-muted">Jabatan karyawan di perusahaan. Hak aksesnya diatur lewat Peran Akses di bawah.</small>
            </div>
            <div class="form-group col-lg-6">
                <label for="position_id">Posisi</label>
                <select class="form-control select2 @error('position_id') is-invalid @enderror" id="position_id" name="position_id" style="width: 100%;">
                    <option value="">-- Pilih Posisi --</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}" @selected((string) old('position_id', $user->position_id) === (string) $position->id)>{{ $position->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="position_id" />
            </div>
            <div class="form-group col-12">
                <label for="approval_id">Approval Line <span class="text-danger d-none" id="approvalRequired">*</span></label>
                <select class="form-control select2 @error('approval_id') is-invalid @enderror" id="approval_id" name="approval_id" style="width: 100%;" @disabled($approvalLocked)>
                    <option value="">-- Tanpa Approval Line --</option>
                    @foreach ($approverGroups as $group => $options)
                        <optgroup label="{{ $group }}">
                            @foreach ($options as $id => $label)
                                <option value="{{ $id }}" @selected($selectedApprovalId === (string) $id)>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-field-error name="approval_id" />
                @if ($approvalLocked)
                    <input type="hidden" name="approval_id" value="{{ auth()->id() }}">
                    <small class="form-text text-muted">Karyawan baru yang Anda tambahkan otomatis menjadi anggota tim Anda.</small>
                @else
                    <small class="form-text text-muted" id="approvalHelp">Atasan yang menyetujui karyawan ini. Saran otomatis diambil dari Kepala Divisi.</small>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Login</h3>
            </div>
            <div class="card-body">
                @unless ($canChangeCredentials)
                    <div class="alert alert-light">Data login karyawan ini hanya dapat diubah admin yang cakupannya meliputi seluruh tim karyawan tersebut.</div>
                @endunless
                <div class="form-group">
                    <label for="username">Username <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('username') is-invalid @enderror" id="username" name="username" maxlength="255" required
                        value="{{ old('username', $user->username) }}" @disabled(! $canChangeCredentials)>
                    <x-field-error name="username" />
                    <small class="form-text text-muted">Username tidak boleh mengandung spasi.</small>
                </div>
                <div class="form-group mb-0">
                    <label for="password">Password @unless ($isEdit)<span class="text-danger">*</span>@endunless</label>
                    <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" maxlength="255" autocomplete="new-password"
                        placeholder="{{ $isEdit ? 'Kosongkan jika tidak diubah' : 'Masukkan password' }}" @required(! $isEdit) @disabled(! $canChangeCredentials)>
                    <x-field-error name="password" />
                </div>
            </div>
        </div>
    </div>
    @if ($canAssignRoles)
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <div class="min-w-0">
                        <h3 class="card-title">Peran Akses</h3>
                        <p class="section-subtitle">Menentukan apa yang boleh dilakukan pengguna ini di aplikasi. Boleh lebih dari satu; hak aksesnya digabung.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <input type="hidden" name="roles_submitted" value="1">
                        <label for="roles">Peran <span class="text-danger">*</span></label>
                        <select class="form-control select2 @error('roles') is-invalid @enderror" id="roles" name="roles[]" multiple style="width: 100%;" required
                            data-placeholder="Pilih peran">
                            @foreach ($roles as $role)
                                <option value="{{ $role->id }}" data-role="{{ $role->name }}" @selected(in_array((string) $role->id, $selectedRoleIds, true))>{{ $role->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="roles[]" />
                        <small class="form-text text-muted">
                            @can('viewAny', Role::class)
                                Isi tiap peran diatur di <a href="{{ route('roles.index') }}" target="_blank" rel="noopener">Peran &amp; Hak Akses</a>.
                            @else
                                Isi tiap peran diatur di menu Peran &amp; Hak Akses.
                            @endcan
                            @unless ($canManageDataAccess) Peran Super Admin dan Admin hanya dapat diberikan oleh Super Admin.@endunless
                        </small>
                    </div>

                    @if ($canManageDataAccess)
                        @unless ($isSuperAdminRecord)
                            <div class="form-group d-none" id="confirmGlobalAccess">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="confirm_global_access" name="confirm_global_access" value="1" @checked(old('confirm_global_access'))>
                                    <label class="custom-control-label" for="confirm_global_access">Saya yakin menjadikan pengguna ini Super Admin</label>
                                </div>
                                <x-field-error name="confirm_global_access" />
                                <small class="form-text text-muted">Super Admin memiliki semua hak akses, melihat seluruh badan usaha, dan dapat memberikan peran Super Admin atau Admin kepada pengguna lain. Pilih peran Admin bila cukup mengelola badan usaha tertentu.</small>
                            </div>
                        @endunless
                        <div class="form-group d-none mb-0" id="dataAccessAreasGroup">
                            <label for="data_access_areas">Badan Usaha yang Dikelola <span class="text-danger">*</span></label>
                            <select class="form-control select2 @error('data_access_areas') is-invalid @enderror" id="data_access_areas" name="data_access_areas[]" multiple style="width: 100%;">
                                @foreach ($allAreas as $area)
                                    <option value="{{ $area->id }}" @selected(in_array((string) $area->id, $dataAccessAreaIds, true))>{{ $area->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="data_access_areas[]" />
                            <small class="form-text text-muted">Berlaku untuk peran Admin: ia melihat karyawan di badan usaha ini, ditambah anggota timnya sendiri.</small>
                        </div>
                    @endif

                    @if ($directPermissions->isNotEmpty())
                        <div class="alert alert-light mt-3 mb-0">
                            <strong>Hak akses di luar peran.</strong> Pengguna ini masih memegang hak akses yang diberikan langsung ke orangnya:
                            {{ $directPermissions->map(fn ($name) => App\Support\Access\PermissionCatalog::label($name))->join('; ') }}.
                            <div class="custom-control custom-checkbox mt-2">
                                <input type="checkbox" class="custom-control-input" id="revoke_direct_permissions" name="revoke_direct_permissions" value="1" @checked(old('revoke_direct_permissions'))>
                                <label class="custom-control-label" for="revoke_direct_permissions">Cabut, supaya aksesnya hanya mengikuti peran</label>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>

@section('footer')
<script>
    $(function () {
        const $jabatan = $('#jabatan_id');
        const $roles = $('#roles');
        const $approval = $('#approval_id');
        const $area = $('#area_id');
        const wasAdmin = @json($isEdit && $user->hasRole(Role::ADMIN));

        function refreshApprovalRequired() {
            $('#approvalRequired').toggleClass('d-none', $jabatan.find('option:selected').data('requires-approval') !== 1);
        }

        // Badan usaha hanya berlaku untuk peran Admin; Super Admin melihat semuanya dan perlu konfirmasi.
        function refreshRoles(changed) {
            const names = $roles.find('option:selected').map((i, option) => $(option).data('role')).get();
            const superAdmin = names.includes(@json(Role::SUPER_ADMIN));
            const admin = names.includes(@json(Role::ADMIN)) && !superAdmin;

            $('#confirmGlobalAccess').toggleClass('d-none', !superAdmin);
            $('#dataAccessAreasGroup').toggleClass('d-none', !admin);

            // Admin baru: default badan usaha karyawan ini sendiri (fail closed seperti DnD).
            if (changed && admin && !wasAdmin && $('#data_access_areas').length && !$('#data_access_areas').val().length && $area.val()) {
                $('#data_access_areas').val([$area.val()]).trigger('change');
            }
        }

        $jabatan.on('change', refreshApprovalRequired);
        $roles.on('change', () => refreshRoles(true));
        refreshApprovalRequired();
        refreshRoles(false);

        @unless ($approvalLocked)
            $('#divisi_id').on('change', function () {
                const params = { divisi_id: $(this).val() || '' };
                @if ($isEdit)
                    params.user = @json($user->id);
                @endif

                $.getJSON(@json(route('user.approvers')), params, function (data) {
                    const current = $approval.val();
                    $approval.find('optgroup').remove();

                    $.each(data.groups, function (group, options) {
                        const $group = $('<optgroup>').attr('label', group);
                        $.each(options, function (id, label) {
                            $group.append($('<option>').val(id).text(label));
                        });
                        $approval.append($group);
                    });

                    const suggestion = data.suggested ? 'Saran: Kepala Divisi ' + data.suggested.nama_lengkap + '.' : 'Divisi ini belum memiliki Kepala Divisi.';
                    $('#approvalHelp').text(suggestion);
                    $approval.val(current || (data.suggested ? String(data.suggested.id) : '')).trigger('change');
                });
            });
        @endunless
    });
</script>
@endsection
