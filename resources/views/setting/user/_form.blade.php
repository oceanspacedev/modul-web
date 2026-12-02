@php
    $isEdit = $user->exists;
    $selectedRoleId = (string) old('role_id', $user->jabatan?->id);
    $selectedApprovalId = (string) old('approval_id', $isEdit ? $user->approval_id : ($approvalLocked ? auth()->id() : ''));
    $isGlobalAdminRecord = $isEdit && $user->isAdmin() && $user->data_access !== \App\Models\User::DATA_ACCESS_SELECTED;
    $dataAccess = old('data_access', $isEdit && $user->isAdmin() ? $user->data_access : \App\Models\User::DATA_ACCESS_SELECTED);
    $dataAccessAreaIds = collect(old('data_access_areas', $isEdit ? $user->dataAccessAreas->pluck('id')->all() : []))->map(fn ($id) => (string) $id)->all();
    // Hak impersonate bisa datang dari jabatan ATAU grant langsung; yang dipakai policy adalah hak efektif.
    $impersonateEfektif = $isEdit && $user->checkPermissionTo(\App\Models\User::IMPERSONATE_PERMISSION);
    $impersonateDariJabatan = $impersonateEfektif && ! $user->canImpersonateDirectly();
    $impersonateDitampilkan = $impersonateDariJabatan ? true : old('impersonate', $impersonateEfektif);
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
                <label for="role_id">Jabatan <span class="text-danger">*</span></label>
                <select class="form-control select2 @error('role_id') is-invalid @enderror" id="role_id" name="role_id" style="width: 100%;" required>
                    <option value="">-- Pilih Jabatan --</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" data-admin="{{ $role->name === 'ADMIN' ? 1 : 0 }}" data-requires-approval="{{ $role->requires_approval ? 1 : 0 }}"
                            @selected($selectedRoleId === (string) $role->id)>{{ $role->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="role_id" />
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

@if ($canManageDataAccess)
    <div class="card d-none" id="dataAccessCard">
        <div class="card-header">
            <div class="min-w-0">
                <h3 class="card-title">Akses Data</h3>
                <p class="section-subtitle">Tentukan badan usaha yang datanya dapat dilihat dan dikelola admin ini.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="form-group">
                <label class="d-block">Cakupan Badan Usaha <span class="text-danger">*</span></label>
                <div class="btn-group btn-group-toggle segmented" data-toggle="buttons">
                    <label class="btn btn-sm {{ $dataAccess === 'all' ? 'active' : '' }}">
                        <input type="radio" name="data_access" value="all" autocomplete="off" @checked($dataAccess === 'all')> Semua Badan Usaha
                    </label>
                    <label class="btn btn-sm {{ $dataAccess === 'selected' ? 'active' : '' }}">
                        <input type="radio" name="data_access" value="selected" autocomplete="off" @checked($dataAccess === 'selected')> Badan Usaha Tertentu
                    </label>
                </div>
                <x-field-error name="data_access" />
            </div>
            @unless ($isGlobalAdminRecord)
                <div class="form-group d-none" id="confirmGlobalAccess">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="confirm_global_access" name="confirm_global_access" value="1" @checked(old('confirm_global_access'))>
                        <label class="custom-control-label" for="confirm_global_access">Saya yakin menjadikan karyawan ini super admin</label>
                    </div>
                    <x-field-error name="confirm_global_access" />
                    <small class="form-text text-muted">Super admin melihat dan mengelola data karyawan di semua badan usaha, dan dapat memberikan jabatan ADMIN kepada karyawan lain. Pilih Badan Usaha Tertentu bila admin cukup mengelola badan usaha tertentu.</small>
                </div>
            @endunless
            <div class="form-group mb-0" id="dataAccessAreasGroup">
                <label for="data_access_areas">Badan Usaha <span class="text-danger">*</span></label>
                <select class="form-control select2 @error('data_access_areas') is-invalid @enderror" id="data_access_areas" name="data_access_areas[]" multiple style="width: 100%;">
                    @foreach ($allAreas as $area)
                        <option value="{{ $area->id }}" @selected(in_array((string) $area->id, $dataAccessAreaIds, true))>{{ $area->name }}</option>
                    @endforeach
                </select>
                <x-field-error name="data_access_areas[]" />
                <small class="form-text text-muted">Admin melihat karyawan di badan usaha ini, ditambah anggota timnya sendiri.</small>
            </div>
        </div>
    </div>
@endif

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
    @if ($canManageTrainer)
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Hak Akses Tambahan</h3>
                </div>
                <div class="card-body">
                    <input type="hidden" name="trainer" value="0">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="trainer" name="trainer" value="1" @checked(old('trainer', $isEdit && $user->isTrainer()))>
                        <label class="custom-control-label" for="trainer">Trainer</label>
                    </div>
                    <small class="form-text text-muted">Memberi akses kelola training, video, dan dokumen di luar hak akses jabatannya.</small>

                    <input type="hidden" name="impersonate" value="0">
                    <div class="custom-control custom-checkbox mt-3">
                        <input type="checkbox" class="custom-control-input" id="impersonate" name="impersonate" value="1" @checked($impersonateDitampilkan) @disabled($impersonateDariJabatan)>
                        <label class="custom-control-label" for="impersonate">Masuk sebagai User Lain (Impersonate)</label>
                    </div>
                    <small class="form-text text-muted">
                        @if ($impersonateDariJabatan)
                            Hak ini berasal dari jabatan {{ $user->jabatan?->name }} sehingga tidak bisa diubah di sini. Cabut lewat hak akses jabatan.
                        @else
                            Boleh masuk sebagai user lain yang bisa ia kelola.
                        @endif
                    </small>

                    <div class="form-group mt-3 mb-0">
                        <label for="od_access">OD Report</label>
                        <select class="form-control @error('od_access') is-invalid @enderror" id="od_access" name="od_access">
                            <option value="">Tidak ada akses</option>
                            @foreach (App\Models\User::OD_ACCESS as $value => $label)
                                <option value="{{ $value }}" @selected(old('od_access', $isEdit ? $user->odReportAccess() : null) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="od_access" />
                        <small class="form-text text-muted">Staff: laporan & dokumen miliknya. Leader: seluruh tim + pengaturan.</small>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@section('footer')
<script>
    $(function () {
        const $role = $('#role_id');
        const $approval = $('#approval_id');
        const $area = $('#area_id');
        const isExistingAdmin = @json($isEdit && $user->isAdmin());

        function selectedRole() {
            return $role.find('option:selected');
        }

        function refreshDataAccess(roleChanged) {
            const isAdmin = selectedRole().data('admin') === 1;
            $('#dataAccessCard').toggleClass('d-none', !isAdmin);
            $('#approvalRequired').toggleClass('d-none', selectedRole().data('requires-approval') !== 1);

            // Admin baru: default Badan Usaha Tertentu dengan area karyawan ini (fail closed seperti DnD).
            if (roleChanged && isAdmin && !isExistingAdmin) {
                $('input[name=data_access][value=selected]').prop('checked', true).parent().addClass('active').siblings().removeClass('active');
                if (!$('#data_access_areas').val().length && $area.val()) {
                    $('#data_access_areas').val([$area.val()]).trigger('change');
                }
            }

            const access = $('input[name=data_access]:checked').val();
            $('#dataAccessAreasGroup').toggleClass('d-none', access !== 'selected');
            $('#confirmGlobalAccess').toggleClass('d-none', access !== 'all');
        }

        $role.on('change', () => refreshDataAccess(true));
        $('input[name=data_access]').on('change', () => refreshDataAccess(false));
        refreshDataAccess(false);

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
