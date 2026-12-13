@extends('layout.main_template')

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Akun Meeting"
            subtitle="Akun penyelenggara untuk mencatat aktivitas peserta di meeting pelatihan. Satu akun bisa dipakai di banyak pelatihan."
            :breadcrumbs="['Pelatihan' => route('training.index'), 'Akun Meeting' => null]">
            <x-slot:actions>
                <button type="button" class="btn btn-primary" data-record-add="#meetingAccountPanel">
                    <i class="fas fa-plus" aria-hidden="true"></i> Tambah Akun
                </button>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash :with-errors="false" />

        <div class="card">
            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $accounts->isEmpty()])>
                <table class="table table-hover mb-0 data-table-grid">
                    <thead>
                        <tr>
                            <th class="dt-col-primary">Nama akun</th>
                            <th>Platform</th>
                            <th>Dipakai di</th>
                            <th>Ditambahkan</th>
                            <th class="text-right col-sticky-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($accounts as $account)
                            @php
                                $accountProvider = $providers[$account->provider] ?? null;
                                $record = json_encode(['id' => $account->id, 'name' => $account->name, 'provider' => $account->provider]);
                                // Pelatihan yang belum selesai menahan penghapusan; yang sudah selesai atau dibatalkan
                                // hanya dilepas dari akun saat akun dihapus.
                                $active = $account->activeTrainings;
                                $past = $account->trainings_count - $active->count();
                                $confirm = "Hapus akun {$account->name}?".($past > 0
                                    ? "\n\nAkun ini pernah dipakai di {$past} pelatihan yang sudah selesai atau dibatalkan. Catatan meeting pelatihan itu tetap tersimpan."
                                    : '');
                            @endphp
                            <tr>
                                <td class="dt-col-primary">
                                    @if ($accountProvider)
                                        <a href="#" class="dt-primary-link dt-truncate" title="{{ $account->name }}" data-record-edit="#meetingAccountPanel" data-record="{{ $record }}">{{ $account->name }}</a>
                                    @else
                                        <span class="dt-primary-text dt-truncate" title="{{ $account->name }}">{{ $account->name }}</span>
                                    @endif
                                </td>
                                <td>{{ $accountProvider?->label() ?? $account->provider }}</td>
                                <td class="text-wrap">
                                    {{-- Tiga pelatihan pertama langsung tampil; sisanya dilipat supaya baris tidak memanjang. --}}
                                    @foreach ($active as $training)
                                        @if ($loop->index === 3)
                                            <details>
                                                <summary class="text-muted small" style="cursor: pointer;">dan {{ $active->count() - 3 }} pelatihan lain yang belum selesai</summary>
                                        @endif
                                        <div class="dt-cell-flex">
                                            <a href="{{ route('training.show', $training) }}" class="dt-truncate dt-truncate-wide" title="{{ $training->title }}">{{ $training->title }}</a>
                                            <x-training-status-badge :status="$training->status" />
                                        </div>
                                        @if ($loop->last && $loop->index >= 3)
                                            </details>
                                        @endif
                                    @endforeach
                                    @if ($past > 0)
                                        <div class="text-muted small">{{ $past }} pelatihan selesai atau dibatalkan</div>
                                    @endif
                                    @if ($active->isNotEmpty())
                                        <div class="text-muted small">Akun bisa dihapus setelah pelatihan di atas selesai atau memakai akun lain.</div>
                                    @elseif ($past === 0)
                                        <span class="text-muted">Belum dipakai</span>
                                    @endif
                                </td>
                                <td class="dt-num">{{ $account->created_at?->format('d/m/Y') }}</td>
                                <td class="text-right text-nowrap col-sticky-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if ($accountProvider)
                                            <button type="button" class="btn btn-default btn-xs" data-record-edit="#meetingAccountPanel" data-record="{{ $record }}">Edit</button>
                                        @endif
                                        @if ($active->isEmpty())
                                            <form action="{{ route('training.meeting-accounts.destroy', $account) }}" method="POST" class="d-inline m-0" data-confirm="{{ $confirm }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                            </form>
                                        @else
                                            <button type="button" class="btn btn-default btn-xs text-danger" disabled title="Masih dipakai pelatihan yang belum selesai">Hapus</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        <x-empty-state icon="fa-video" title="Belum ada akun meeting" text="Tambahkan akun penyelenggara untuk mulai mencatat aktivitas peserta di meeting pelatihan.">
                                            <button type="button" class="btn btn-primary btn-sm" data-record-add="#meetingAccountPanel">Tambah Akun</button>
                                        </x-empty-state>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-list-footer :items="$accounts" noun="akun" />
        </div>
    </div>
</section>

<x-record-panel id="meetingAccountPanel" noun="Akun Meeting" :store-url="route('training.meeting-accounts.store')" :update-url="route('training.meeting-accounts.update', '__ID__')">
    <div class="form-group">
        <label for="meeting-account-provider">Platform <span class="text-danger">*</span></label>
        <select id="meeting-account-provider" class="form-control @error('provider') is-invalid @enderror" name="provider" required data-account-provider>
            @foreach ($providers as $key => $provider)
                <option value="{{ $key }}" @selected(old('provider') === $key)>{{ $provider->label() }}</option>
            @endforeach
        </select>
        {{-- Saat mengedit, pilihan platform dikunci. Nilainya tetap ikut terkirim lewat kolom ini supaya panel yang
             dibuka lagi setelah validasi gagal menampilkan kolom kredensial platform yang sama. --}}
        <input type="hidden" name="provider" data-account-provider-lock disabled>
        @error('provider')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <small class="form-text text-muted" data-account-edit-only hidden>Platform akun tidak bisa diganti.</small>
    </div>
    <div class="form-group">
        <label for="meeting-account-name">Nama akun <span class="text-danger">*</span></label>
        <input id="meeting-account-name" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" maxlength="100" placeholder="Contoh: Akun Tim OD" required>
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    <p class="text-muted small" data-account-edit-only hidden>Kredensial yang tersimpan tidak ditampilkan. Kosongkan kolom di bawah untuk tetap memakainya, atau isi semuanya untuk menggantinya.</p>
    @foreach ($providers as $key => $provider)
        {{-- Hanya kolom kredensial platform terpilih yang tampil dan ikut terkirim (diatur skrip di bawah). --}}
        <fieldset data-provider-credentials="{{ $key }}" hidden disabled>
            @if ($key === 'zoom')
                <p class="text-muted small">Gunakan kredensial General App dengan Meeting SDK dari akun Zoom yang mengadakan pelatihan.
                    <a href="https://developers.zoom.us/docs/meeting-sdk/get-credentials/" target="_blank" rel="noopener noreferrer">Panduan kredensial Zoom</a>
                </p>
            @endif
            @foreach ($provider->credentialFields() as $field => $definition)
                @php
                    // Pesan error hanya untuk platform yang tadi dikirim; nama kolom bisa sama antarplatform.
                    $fieldError = old('provider') === $key ? $errors->first("credentials.$field") : '';
                @endphp
                <div class="form-group">
                    <label for="meeting-account-{{ $key }}-{{ $field }}">{{ $definition['label'] }}</label>
                    @if ($definition['multiline'] ?? false)
                        <textarea id="meeting-account-{{ $key }}-{{ $field }}" @class(['form-control', 'is-invalid' => $fieldError !== '']) name="credentials[{{ $field }}]" rows="4"
                            maxlength="{{ $definition['max'] ?? 512 }}" autocomplete="off" autocapitalize="off" spellcheck="false"></textarea>
                    @else
                        <input id="meeting-account-{{ $key }}-{{ $field }}" @class(['form-control', 'is-invalid' => $fieldError !== '']) name="credentials[{{ $field }}]" maxlength="{{ $definition['max'] ?? 512 }}"
                            type="{{ $definition['secret'] ? 'password' : 'text' }}" autocomplete="{{ $definition['secret'] ? 'new-password' : 'off' }}"
                            autocapitalize="off" spellcheck="false">
                    @endif
                    @if ($fieldError !== '')
                        <div class="invalid-feedback">{{ $fieldError }}</div>
                    @endif
                    @isset($definition['help'])<small class="form-text text-muted">{{ $definition['help'] }}</small>@endisset
                </div>
            @endforeach
        </fieldset>
    @endforeach
</x-record-panel>

<script>
    // jQuery dan script.js dimuat setelah isi halaman, jadi panel disiapkan begitu dokumen selesai dimuat.
    document.addEventListener('DOMContentLoaded', () => {
        const panel = document.getElementById('meetingAccountPanel');
        const form = panel.closest('form');
        const provider = form.querySelector('[data-account-provider]');
        const lock = form.querySelector('[data-account-provider-lock]');
        const recordId = form.querySelector('input[name="_record_id"]');
        const groups = form.querySelectorAll('[data-provider-credentials]');
        const editNotes = form.querySelectorAll('[data-account-edit-only]');

        // Menyesuaikan panel dengan modenya. Tambah: platform bisa dipilih dan kredensialnya wajib. Edit: platform
        // dikunci dan kredensial boleh dikosongkan (tidak diganti).
        function sync() {
            const editing = recordId.value !== '';
            // Panel Tambah mengosongkan semua kolom, termasuk pilihan platform: kembalikan ke platform pertama.
            if (provider.value === '' && provider.options.length > 0) {
                provider.selectedIndex = 0;
                $(provider).trigger('change.select2');
            }
            provider.disabled = editing;
            lock.disabled = !editing;
            lock.value = provider.value;
            for (const group of groups) {
                const active = group.dataset.providerCredentials === provider.value;
                group.hidden = !active;
                group.disabled = !active;
                for (const field of group.querySelectorAll('[name^="credentials["]')) {
                    field.required = active && !editing;
                }
            }
            for (const note of editNotes) {
                note.hidden = !editing;
            }
        }

        $(provider).on('change', sync);
        $(panel).on('show.bs.modal', sync);
        sync();
    });
</script>
@endsection
