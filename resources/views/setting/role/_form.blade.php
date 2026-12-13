@use('App\Support\Access\PermissionCatalog')
{{--
    Isi form Peran (tambah dan edit), mengikuti form peran filament-shield: nama peran, "Pilih semua", lalu hak akses
    per tab (Data, Halaman, Khusus). Di tab Data tiap subjek punya bagiannya sendiri dengan pilih semua / kosongkan.

    $role      peran yang diedit (kosong saat menambah)
    $granted   nama hak akses yang sudah dicentang
--}}
@php
    $checked = collect(old('permissions', $granted))->flip();
    $counts = PermissionCatalog::counts();
    $total = array_sum($counts);
    $inputId = fn (string $permission) => 'perm-'.Str::slug(str_replace(':', '-', $permission));
    $groups = [
        PermissionCatalog::TAB_PAGES => PermissionCatalog::pages(),
        PermissionCatalog::TAB_CUSTOM => PermissionCatalog::custom(),
    ];
@endphp

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Peran</h3>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="form-group col-lg-6 mb-lg-0">
                <label for="name">Nama Peran <span class="text-danger">*</span></label>
                <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="100" required
                    value="{{ old('name', $role->name) }}" placeholder="Contoh: Admin Pelatihan" @readonly($role->exists && $role->isSystem())>
                <x-field-error name="name" />
                <small class="form-text text-muted">
                    @if ($role->exists && $role->isSystem())
                        Nama peran sistem dipakai langsung oleh aplikasi, jadi tidak dapat diubah.
                    @else
                        Nama peran akses di aplikasi ini, bukan jabatan karyawan. Contoh: Admin Pelatihan, Pengelola Dokumen.
                    @endif
                </small>
            </div>
            <div class="form-group col-lg-6 mb-0">
                <label class="d-block" for="permSelectAll">Semua Hak Akses</label>
                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="permSelectAll" data-perm-all>
                    <label class="custom-control-label" for="permSelectAll">Pilih semua</label>
                </div>
                <small class="form-text text-muted">Mencentang semua hak akses yang ada saat ini. Hak akses yang ditambahkan kemudian tidak ikut otomatis; hanya Super Admin yang selalu memiliki semuanya.</small>
            </div>
        </div>
    </div>
</div>

<div class="card" data-perm-form>
    <div class="card-header">
        <div class="min-w-0">
            <h3 class="card-title">Hak Akses</h3>
            <p class="section-subtitle">Centang yang boleh dilakukan pemegang peran ini. <span data-perm-total-selected>{{ $checked->intersectByKeys(array_flip(PermissionCatalog::names()))->count() }}</span> dari {{ $total }} dipilih.</p>
        </div>
        <div class="search-field perm-search">
            <i class="fas fa-search search-field-icon" aria-hidden="true"></i>
            <input type="search" placeholder="Cari hak akses..." aria-label="Cari hak akses" autocomplete="off" data-perm-search>
        </div>
    </div>
    <div class="card-body">
        <x-field-error name="permissions[]" />

        <ul class="nav nav-tabs mb-3" role="tablist">
            @foreach (PermissionCatalog::TABS as $tab => $meta)
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => $loop->first]) id="perm-tab-{{ $tab }}" data-toggle="tab" href="#perm-pane-{{ $tab }}" role="tab"
                        aria-controls="perm-pane-{{ $tab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-perm-tab="{{ $tab }}">
                        <i class="{{ $meta['icon'] }} mr-1" aria-hidden="true"></i> {{ $meta['label'] }}
                        <span class="badge badge-secondary ml-1"><span data-perm-tab-selected>0</span>/{{ $counts[$tab] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="tab-content">
            {{-- DATA: satu bagian per subjek --}}
            <div class="tab-pane fade show active" id="perm-pane-{{ PermissionCatalog::TAB_RESOURCES }}" role="tabpanel"
                aria-labelledby="perm-tab-{{ PermissionCatalog::TAB_RESOURCES }}" data-perm-pane="{{ PermissionCatalog::TAB_RESOURCES }}">
                <div class="row">
                    @foreach (PermissionCatalog::resources() as $subject => $resource)
                        <div class="col-lg-6 mb-3" data-perm-section>
                            <div class="perm-section h-100">
                                <div class="perm-section-head">
                                    <div class="min-w-0">
                                        <strong><i class="{{ $resource['icon'] }} text-muted mr-1" aria-hidden="true"></i> {{ $resource['label'] }}</strong>
                                        <span class="text-muted small ml-1"><span data-perm-section-selected>0</span>/{{ count($resource['permissions']) }}</span>
                                        <span class="d-block text-muted small">{{ $resource['description'] }}</span>
                                    </div>
                                    <div class="perm-section-actions">
                                        <button type="button" class="btn btn-link btn-xs p-0" data-perm-section-all>Pilih semua</button>
                                        <button type="button" class="btn btn-link btn-xs p-0 text-muted" data-perm-section-none>Kosongkan</button>
                                    </div>
                                </div>
                                @foreach ($resource['permissions'] as $permission => $label)
                                    <div class="custom-control custom-checkbox perm-item" data-perm-item data-perm-text="{{ Str::lower($resource['label'].' '.$label.' '.$permission) }}">
                                        <input type="checkbox" class="custom-control-input" name="permissions[]" value="{{ $permission }}" id="{{ $inputId($permission) }}"
                                            data-perm @checked($checked->has($permission))>
                                        <label class="custom-control-label font-weight-normal" for="{{ $inputId($permission) }}">
                                            {{ $label }} <code class="perm-code">{{ $permission }}</code>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- HALAMAN dan KHUSUS: satu daftar --}}
            @foreach ($groups as $tab => $permissions)
                <div class="tab-pane fade" id="perm-pane-{{ $tab }}" role="tabpanel" aria-labelledby="perm-tab-{{ $tab }}" data-perm-pane="{{ $tab }}">
                    <div class="perm-section" data-perm-section>
                        <div class="perm-section-head">
                            <div class="min-w-0">
                                <strong>{{ $tab === PermissionCatalog::TAB_PAGES ? 'Halaman yang boleh dibuka' : 'Hak akses khusus' }}</strong>
                                <span class="text-muted small ml-1"><span data-perm-section-selected>0</span>/{{ count($permissions) }}</span>
                            </div>
                            <div class="perm-section-actions">
                                <button type="button" class="btn btn-link btn-xs p-0" data-perm-section-all>Pilih semua</button>
                                <button type="button" class="btn btn-link btn-xs p-0 text-muted" data-perm-section-none>Kosongkan</button>
                            </div>
                        </div>
                        @foreach ($permissions as $permission => $meta)
                            <div class="custom-control custom-checkbox perm-item" data-perm-item data-perm-text="{{ Str::lower($meta['label'].' '.$meta['description'].' '.$permission) }}">
                                <input type="checkbox" class="custom-control-input" name="permissions[]" value="{{ $permission }}" id="{{ $inputId($permission) }}"
                                    data-perm @checked($checked->has($permission))>
                                <label class="custom-control-label font-weight-normal" for="{{ $inputId($permission) }}">
                                    {{ $meta['label'] }} <code class="perm-code">{{ $permission }}</code>
                                    <span class="d-block text-muted small">{{ $meta['description'] }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-muted mb-0 mt-2" data-perm-empty hidden>Tidak ada hak akses yang cocok dengan pencarian ini.</p>
    </div>
</div>

@section('footer')
<script>
    // Form hak akses peran: hitungan per bagian/tab, pilih semua, dan pencarian. Tanpa JavaScript kotak centangnya
    // tetap bisa dipakai apa adanya.
    $(function () {
        const $form = $('[data-perm-form]');
        const $boxes = $form.find('[data-perm]');
        const $all = $('[data-perm-all]');

        function refresh() {
            $form.find('[data-perm-section]').each(function () {
                const $section = $(this);
                $section.find('[data-perm-section-selected]').text($section.find('[data-perm]:checked').length);
            });
            $form.find('[data-perm-pane]').each(function () {
                const tab = $(this).data('perm-pane');
                $('[data-perm-tab="' + tab + '"] [data-perm-tab-selected]').text($(this).find('[data-perm]:checked').length);
            });

            const selected = $boxes.filter(':checked').length;
            $form.find('[data-perm-total-selected]').text(selected);
            $all.prop({ checked: selected === $boxes.length, indeterminate: selected > 0 && selected < $boxes.length });
        }

        $boxes.on('change', refresh);
        $all.on('change', function () {
            $boxes.prop('checked', this.checked);
            refresh();
        });
        $form.on('click', '[data-perm-section-all], [data-perm-section-none]', function () {
            // Hanya yang sedang tampil, supaya hasil pencarian bisa dipilih sekaligus tanpa menyentuh yang lain.
            $(this).closest('[data-perm-section]').find('[data-perm-item]:not([hidden]) [data-perm]')
                .prop('checked', $(this).is('[data-perm-section-all]'));
            refresh();
        });

        $form.find('[data-perm-search]').on('input', function () {
            const words = this.value.toLowerCase().trim().split(/\s+/).filter(Boolean);

            $form.find('[data-perm-item]').each(function () {
                const text = String($(this).data('perm-text'));
                $(this).prop('hidden', !words.every((word) => text.includes(word)));
            });
            $form.find('[data-perm-section]').each(function () {
                $(this).prop('hidden', $(this).find('[data-perm-item]:not([hidden])').length === 0);
            });

            // Tab tanpa hasil diredupkan; bila tab yang terbuka kosong, pindah ke tab pertama yang ada hasilnya.
            let firstMatch = null;
            $form.find('[data-perm-pane]').each(function () {
                const matches = $(this).find('[data-perm-item]:not([hidden])').length;
                const $tab = $('[data-perm-tab="' + $(this).data('perm-pane') + '"]');
                $tab.toggleClass('text-muted', matches === 0);
                if (matches > 0 && firstMatch === null) {
                    firstMatch = $tab;
                }
            });
            $form.find('[data-perm-empty]').prop('hidden', firstMatch !== null);
            if (firstMatch !== null && $form.find('.tab-pane.active [data-perm-item]:not([hidden])').length === 0) {
                firstMatch.tab('show');
            }
        });

        refresh();
    });
</script>
@endsection
