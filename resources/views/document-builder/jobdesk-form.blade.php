@extends('layout.main_template')
@use('App\Models\DocumentDraft')
@use('App\Support\JobDescription')

{{--
    Form Job Description satu halaman: poin jobdesk mentah (file atau teks) lalu identitas jabatan dan kop. Langkah yang
    ditambahkan OD Leader lewat "Atur langkah" tampil sesudah Bawahan Langsung; langkah bawaan yang dihapusnya tidak tampil.
--}}
@php
    $questions = collect($template['questions'])->keyBy('key');
    $action = $draft ? route('document-builder.recompose', $draft) : route('document-builder.store', $category);
    $answer = fn (string $key) => old('answers.'.$key, $answers[$key] ?? '');
    $rawKey = $sourceQuestion;
    $rawError = $rawKey ? $errors->first('answers.'.$rawKey) : null;
    $hasFile = $draft?->source_path || ($attachment && ! $draft);
    $tab = $rawKey && ((filled($answer($rawKey)) && ! $hasFile) || $rawError) ? 'text' : 'file';
    // Tanpa nama posisi, bawaannya Leader ke atas; begitu namanya diisi, level mengikuti namanya sampai dipilih sendiri.
    $title = $answer('title');
    $level = (string) old('is_leader', (int) ($draft ? $draft->is_leader : blank($title) || JobDescription::isLeaderTitle($title)));
    $logoUrl = $draft?->logo_path ? App\Support\StorageUrl::for($draft->logo_path) : null;
    // Urutan isian; kunci yang bukan langkah form adalah kolom draf.
    $fields = collect(['company', 'title', 'document_number', 'revision', 'department', 'is_leader', 'reports_to', 'subordinates'])
        ->filter(fn (string $key) => ! in_array($key, ['title', 'department', 'reports_to', 'subordinates'], true) || $questions->has($key))
        ->merge($questions->keys()->diff(['title', 'department', 'reports_to', 'subordinates', $rawKey]));
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header :title="($draft ? 'Susun Ulang · ' : '').$category->name" :subtitle="$draft ? 'Ubah data, AI menyusun ulang isinya' : 'Unggah poin mentah, AI yang menyusun jobdesknya'"
            :breadcrumbs="$draft
                ? ['Dokumen Builder' => route('document-builder.index'), $draft->title => route('document-builder.edit', $draft), 'Susun Ulang' => null]
                : ['Dokumen Builder' => route('document-builder.index'), 'Buat' => route('document-builder.create'), $category->code => null]" />
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <div class="jd-form">
            <x-flash />

            @if ($source?->documentRequest)
                @php($origin = $source->documentRequest)
                <div class="alert alert-light border d-flex align-items-start gap-2">
                    <i class="fas fa-inbox text-info mt-1 flex-shrink-0"></i>
                    <div class="small min-w-0 text-break">
                        <strong>Dari permintaan <span class="badge badge-info">{{ $origin->code }}</span></strong>
                        · {{ $origin->nama }}@if (filled($origin->jabatan) || filled($origin->departemen)) ({{ collect([$origin->jabatan, $origin->departemen])->filter()->implode(', ') }})@endif{{ $source->prioritas ? ' · Prioritas '.$source->prioritas : '' }}
                        <div class="text-muted">{{ $draft ? 'Data permintaan ikut dikirim ke AI.' : 'Isian terisi dari permintaan. Cek dan lengkapi dulu, data permintaan juga ikut dikirim ke AI.' }}</div>
                    </div>
                </div>
            @endif

            <form action="{{ $action }}" method="POST" enctype="multipart/form-data" id="jobdeskForm" novalidate>
                @csrf
                @if ($source && ! $draft)
                    <input type="hidden" name="permintaan" value="{{ $source->id }}">
                @endif

                @if ($rawKey)
                    @php($raw = $questions[$rawKey])
                    <div class="card">
                        <div class="card-header d-flex align-items-center">
                            <h3 class="card-title">Upload Dokumen Mentah</h3>
                            <div class="btn-group btn-group-toggle segmented ml-auto" role="group" aria-label="Bentuk poin jobdesk">
                                @foreach (['file' => 'File', 'text' => 'Teks'] as $key => $label)
                                    <button type="button" class="btn {{ $tab === $key ? 'active' : '' }}" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" data-source-tab="{{ $key }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="card-body">
                            {{-- File dan teks boleh dikirim bersama; tombol File / Teks hanya menampilkan salah satunya. --}}
                            <div data-source-pane="file" @if ($tab !== 'file') hidden @endif>
                                @if ($draft?->source_path)
                                    <div class="d-flex align-items-center gap-2 mb-2 small">
                                        <i class="far fa-file-alt flex-shrink-0"></i>
                                        <span class="text-truncate min-w-0">{{ $draft->source_name }}</span>
                                        <div class="custom-control custom-checkbox ml-auto flex-shrink-0">
                                            <input type="checkbox" class="custom-control-input" id="remove_source" name="remove_source" value="1" @checked(old('remove_source')) data-source-alt="unchecked">
                                            <label class="custom-control-label" for="remove_source">Jangan pakai lagi</label>
                                        </div>
                                    </div>
                                @elseif ($attachment)
                                    <div class="custom-control custom-checkbox mb-2 small">
                                        <input type="checkbox" class="custom-control-input" id="use_attachment" name="use_attachment" value="{{ $attachment->id }}"
                                            @checked(session()->hasOldInput() ? old('use_attachment') : ! $draft) data-source-alt="checked">
                                        <label class="custom-control-label text-break" for="use_attachment">Pakai file dari pemohon: <i class="far {{ $attachment->icon() }}"></i> {{ $attachment->name }}</label>
                                    </div>
                                    @error('use_attachment')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                @endif
                                <x-file-dropzone name="source" id="source" :max-mb="15" :extensions="DocumentDraft::SOURCE_EXTENSIONS"
                                    types="DOCX, PDF, atau TXT" data-source-alt="file"
                                    :title="$hasFile ? 'Pilih atau seret file pengganti' : 'Pilih atau seret file .docx, .pdf, atau .txt'" />
                            </div>
                            <div data-source-pane="text" @if ($tab !== 'text') hidden @endif>
                                <label for="q_{{ $rawKey }}" class="sr-only">{{ $raw['label'] }}</label>
                                <textarea class="form-control @if ($rawError) is-invalid @endif" id="q_{{ $rawKey }}" name="answers[{{ $rawKey }}]" rows="8"
                                    maxlength="{{ App\Support\DocumentBuilderTemplates::answerMax($rawKey) }}" placeholder="{{ $raw['placeholder'] }}"
                                    @if ($raw['required']) data-need="ai" @endif data-raw>{{ $answer($rawKey) }}</textarea>
                            </div>
                            <div class="invalid-feedback jd-raw-error" data-raw-error @unless ($rawError) hidden @endunless>{{ $rawError ?: 'Tempel '.Str::lower($raw['label']).' atau unggah filenya.' }}</div>
                        </div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-header"><h3 class="card-title">Identitas Jabatan</h3></div>
                    <div class="card-body pb-2">
                        <div class="form-row">
                            @foreach ($fields as $key)
                                @switch($key)
                                    @case('company')
                                        <div class="col-sm-6 form-group">
                                            <label for="company" class="jd-field-label">Badan Usaha</label>
                                            <input type="text" class="form-control @error('company') is-invalid @enderror" id="company" name="company" maxlength="150" value="{{ old('company', $company) }}" placeholder="Nama perusahaan di kop">
                                            @error('company')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                        @break
                                    @case('document_number')
                                        <div class="col-sm-6 form-group">
                                            <label for="document_number" class="jd-field-label">Nomor Dokumen</label>
                                            <input type="text" class="form-control @error('document_number') is-invalid @enderror" id="document_number" name="document_number" maxlength="60" value="{{ old('document_number', $draft?->document_number) }}" placeholder="000/JD-...">
                                            @error('document_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                        @break
                                    @case('revision')
                                        <div class="col-sm-6">
                                            <div class="form-row">
                                                <div class="col-5 form-group">
                                                    <label for="revision" class="jd-field-label">Revisi</label>
                                                    <input type="text" class="form-control @error('revision') is-invalid @enderror" id="revision" name="revision" maxlength="20" value="{{ old('revision', $draft ? $draft->revision : '00') }}">
                                                    @error('revision')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                                <div class="col-7 form-group">
                                                    <label for="effective_date" class="jd-field-label">Tanggal</label>
                                                    <input type="date" class="form-control @error('effective_date') is-invalid @enderror" id="effective_date" name="effective_date"
                                                        value="{{ old('effective_date', $draft ? $draft->effective_date?->format('Y-m-d') : today()->format('Y-m-d')) }}">
                                                    @error('effective_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                                </div>
                                            </div>
                                        </div>
                                        @break
                                    @case('is_leader')
                                        <div class="col-sm-6 form-group">
                                            <label for="is_leader" class="jd-field-label">Level Jabatan</label>
                                            <select class="custom-select @error('is_leader') is-invalid @enderror" id="is_leader" name="is_leader" aria-describedby="is_leader_hint" @if (! $draft && ! session()->hasOldInput()) data-leader-titles="{{ JobDescription::LEADER_TITLES }}" @endif>
                                                <option value="0" @selected($level === '0')>Staff / Non-Leader</option>
                                                <option value="1" @selected($level === '1')>Leader ke atas</option>
                                            </select>
                                            @error('is_leader')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            <small class="form-text text-muted" id="is_leader_hint">Leader ke atas mendapat bagian Wewenang</small>
                                        </div>
                                        @break
                                    @default
                                        @php($question = $questions[$key])
                                        @php($error = $errors->first('answers.'.$key))
                                        @php($need = $key === 'title' ? 'manual ai' : ($question['required'] ? 'ai' : null))
                                        <div class="{{ $question['type'] === 'textarea' ? 'col-12' : 'col-sm-6' }} form-group">
                                            <label for="q_{{ $key }}" class="jd-field-label">{{ $question['label'] }}@if ($need)<span class="text-danger">*</span>@endif</label>
                                            @if ($question['type'] === 'textarea')
                                                <textarea class="form-control @if ($error) is-invalid @endif" id="q_{{ $key }}" name="answers[{{ $key }}]" rows="3"
                                                    maxlength="{{ App\Support\DocumentBuilderTemplates::answerMax($key) }}" placeholder="{{ $question['placeholder'] }}" @if ($need) data-need="{{ $need }}" @endif>{{ $answer($key) }}</textarea>
                                            @else
                                                <input type="text" class="form-control @if ($error) is-invalid @endif" id="q_{{ $key }}" name="answers[{{ $key }}]" value="{{ $answer($key) }}"
                                                    maxlength="{{ App\Support\DocumentBuilderTemplates::answerMax($key) }}" placeholder="{{ $question['placeholder'] }}" @if ($need) data-need="{{ $need }}" @endif>
                                            @endif
                                            <div class="invalid-feedback">{{ $error ?: ($key === 'title' ? 'Nama posisi wajib diisi.' : Str::ucfirst(Str::lower($question['label'])).' wajib diisi untuk Generate Dokumen.') }}</div>
                                        </div>
                                @endswitch
                            @endforeach
                        </div>

                        <hr class="mt-0 mb-3">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <div class="jd-logo-box flex-shrink-0">
                                <img src="{{ $logoUrl }}" alt="Logo kop" data-logo-preview @unless ($logoUrl) hidden @endunless>
                                <span data-logo-placeholder @if ($logoUrl) hidden @endif>Logo</span>
                            </div>
                            <div class="flex-fill min-w-0">
                                <div class="font-weight-bold small">Logo Kop Perusahaan</div>
                                <div class="small text-muted">{{ $draft?->logo_path ? 'Kosongkan untuk tetap memakai logo ini' : 'Kosongkan untuk memakai logo terakhir badan usaha ini' }}</div>
                                @error('logo')<div class="small text-danger">{{ $message }}</div>@enderror
                            </div>
                            <input type="file" class="d-none" id="logo" name="logo" accept=".png,.jpg,.jpeg,image/png,image/jpeg" data-logo-input>
                            <button type="button" class="btn btn-default btn-sm flex-shrink-0" data-logo-pick><i class="fas fa-upload"></i> Upload</button>
                        </div>
                    </div>
                </div>

                @if ($aiReady)
                    <button type="submit" name="mode" value="ai" class="btn btn-primary btn-block btn-lg"
                        @if ($draft && $draft->hasContent()) data-confirm="Isi dokumen yang sekarang akan diganti hasil AI. Lanjutkan?" @endif>
                        <i class="fas fa-magic"></i> Generate Dokumen
                    </button>
                @else
                    <div class="alert alert-light border small mb-2">AI belum aktif. Dokumen diisi manual.</div>
                @endif
                <button type="submit" name="mode" value="manual" class="btn btn-block {{ $aiReady ? 'btn-link text-muted' : 'btn-primary' }}">Isi Manual</button>

                @can('Manage:OdReport')
                    <div class="text-center small mt-2"><a href="{{ route('document-category.builder-steps.edit', $category) }}"><i class="fas fa-sliders-h"></i> Atur langkah</a></div>
                @endcan
            </form>
        </div>
    </div>
</section>

<style>
    .jd-form { max-width: 640px; margin: 0 auto; }
    /* Pesan poin mentah berada di luar isiannya, jadi tampil lewat [hidden], bukan lewat .is-invalid. */
    .jd-raw-error:not([hidden]) { display: block; }
    .jd-field-label { font-size: .8125rem; font-weight: 600; margin-bottom: .25rem; }
    .jd-logo-box { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; overflow: hidden; border: 1px solid var(--gray-200); border-radius: var(--radius-lg); background: var(--surface); color: var(--gray-500); font-size: .6875rem; }
    .jd-logo-box img { max-width: 100%; max-height: 100%; object-fit: contain; }
</style>
@endsection

@section('footer')
<script>
    (function () {
        const form = document.getElementById('jobdeskForm');

        const tabs = [...form.querySelectorAll('[data-source-tab]')];
        tabs.forEach(tab => tab.addEventListener('click', () => {
            tabs.forEach(t => { t.classList.toggle('active', t === tab); t.setAttribute('aria-pressed', t === tab ? 'true' : 'false'); });
            form.querySelectorAll('[data-source-pane]').forEach(pane => { pane.hidden = pane.dataset.sourcePane !== tab.dataset.sourceTab; });
        }));

        const logo = form.querySelector('[data-logo-input]');
        form.querySelector('[data-logo-pick]').addEventListener('click', () => logo.click());
        logo.addEventListener('change', () => {
            if (!logo.files.length) return;
            const preview = form.querySelector('[data-logo-preview]');
            preview.src = URL.createObjectURL(logo.files[0]);
            preview.hidden = false;
            form.querySelector('[data-logo-placeholder]').hidden = true;
        });

        // Level mengikuti nama posisi sampai pengguna memilihnya sendiri.
        const level = form.querySelector('[data-leader-titles]');
        const title = form.querySelector('#q_title');
        if (level && title) {
            const leaderTitle = new RegExp(level.dataset.leaderTitles, 'iu');
            let guessing = false;
            let chosen = false;
            level.addEventListener('change', () => { chosen = chosen || !guessing; });
            title.addEventListener('input', () => {
                const value = title.value.trim() === '' || leaderTitle.test(title.value) ? '1' : '0';
                if (chosen || level.value === value) return;
                guessing = true;
                level.value = value;
                level.dispatchEvent(new Event('change', { bubbles: true }));
                guessing = false;
            });
        }

        // Poin mentah juga terjawab oleh file: unggahan baru, lampiran pemohon yang dicentang, atau file tersimpan yang
        // tidak dicentang "Jangan pakai lagi".
        const rawError = form.querySelector('[data-raw-error]');
        const byFile = el => el.type === 'file' ? el.files.length > 0 : el.checked === (el.dataset.sourceAlt === 'checked');
        const answered = el => el.value.trim() !== '' || (el.matches('[data-raw]') && [...form.querySelectorAll('[data-source-alt]')].some(byFile));
        function mark(el, invalid) {
            el.classList.toggle('is-invalid', invalid);
            if (el.matches('[data-raw]')) rawError.hidden = !invalid;
        }
        form.addEventListener('input', event => { if (event.target.matches('[data-need]')) mark(event.target, false); });
        form.addEventListener('change', event => {
            const raw = form.querySelector('[data-raw]');
            // File yang ditolak sudah diberi alasannya oleh kotak unggah.
            if (raw && (answered(raw) || event.target.type === 'file')) mark(raw, false);
        });

        form.addEventListener('submit', event => {
            const mode = event.submitter ? event.submitter.value : 'manual';
            const missing = [...form.querySelectorAll('[data-need]')].filter(el => el.dataset.need.split(' ').includes(mode) && !answered(el));
            missing.forEach(el => mark(el, true));
            if (missing.length) {
                event.preventDefault();
                const first = missing[0];
                (first.closest('[hidden]') ? rawError : first).scrollIntoView({ block: 'center' });
                if (!first.closest('[hidden]')) first.focus({ preventScroll: true });
                return;
            }
            const button = event.submitter;
            if (button) setTimeout(() => { button.disabled = true; }, 0);
        });
    })();
</script>
@endsection
