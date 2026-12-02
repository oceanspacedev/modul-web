@extends('layout.main_template')

@php
    $rows = old('fields', $fields);
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header :title="'Form Pengajuan · '.$category->code" subtitle="Kolom detail dokumen yang diisi pemohon di Permintaan Dokumen dan helpdesk"
            :breadcrumbs="['Kategori Dokumen' => route('document-category.index'), $category->code => route('document-category.edit', $category), 'Form Pengajuan' => null]">
            <x-slot:actions>
                @if ($category->is_active)
                    <a href="{{ route('document-request.create', ['kategori' => $category->code]) }}" class="btn btn-default" target="_blank"><i class="far fa-eye"></i> Lihat Form</a>
                @endif
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <div class="row">
            <div class="col-xl-8">
                <form action="{{ route('document-category.request-form.update', $category) }}" method="POST" id="fieldsForm" novalidate>
                    @csrf
                    @method('PUT')
                    <div class="card">
                        <div class="card-header d-flex align-items-center">
                            <h3 class="card-title" id="fieldCount">{{ count($rows) }} Kolom</h3>
                            <span class="ml-auto badge {{ $customized ? 'badge-primary' : 'badge-light border' }}" title="{{ $customized ? 'Kolom sudah diatur untuk kategori ini' : 'Kategori ini masih memakai kolom bawaan aplikasi' }}">{{ $customized ? 'Sudah diubah' : 'Masih bawaan' }}</span>
                        </div>
                        <div class="card-body p-0">
                            @foreach ($errors->get('fields') as $message)
                                <div class="alert alert-danger m-3">{{ $message }}</div>
                            @endforeach
                            <div class="step-fixed">
                                <span class="step-num"><i class="fas fa-lock"></i></span>
                                <div class="step-text">
                                    <div class="step-label">Judul dokumen <span class="badge badge-danger-soft">Wajib</span> <span class="badge badge-light border">Selalu ada</span></div>
                                    <div class="step-hint">Prioritas juga selalu ditanyakan di bawah kolom-kolom ini.</div>
                                </div>
                            </div>
                            <div id="fieldList">
                                @foreach ($rows as $index => $field)
                                    @include('document-category._request-field', ['index' => $index, 'field' => $field])
                                @endforeach
                            </div>
                            <button type="button" class="step-add" id="addField"><i class="fas fa-plus"></i> Tambah kolom</button>
                        </div>
                        <div class="card-footer d-flex flex-wrap align-items-center gap-2">
                            <span class="small text-warning" data-dirty-note hidden><i class="fas fa-circle" style="font-size: .5rem;"></i> Belum disimpan</span>
                            <div class="ml-auto d-flex flex-wrap align-items-center gap-2">
                                @if ($customized)
                                    <button type="submit" form="resetForm" class="btn btn-link btn-sm text-muted" data-confirm="Kembalikan kolom ke bawaan? Perubahan sekarang dihapus.">Kembalikan ke bawaan</button>
                                @endif
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                            </div>
                        </div>
                    </div>
                </form>
                <form action="{{ route('document-category.request-form.reset', $category) }}" method="POST" id="resetForm" class="d-none">
                    @csrf
                    @method('DELETE')
                </form>
            </div>

            <div class="col-xl-4">
                {{-- Pratinjau kartu dokumen seperti yang dilihat pemohon; ikut berubah saat kolom diubah (belum perlu disimpan). --}}
                <div class="card request-preview-card">
                    <div class="card-header d-flex align-items-center">
                        <h3 class="card-title"><i class="far fa-eye"></i> Pratinjau</h3>
                        <span class="ml-auto small text-muted">Tampilan untuk pemohon</span>
                    </div>
                    <div class="card-body">
                        <div class="preview-field">
                            <div class="preview-label">Judul dokumen <span class="text-danger">*</span></div>
                            <div class="preview-input">{{ $category->hasTemplate() ? 'Contoh: Admin Gudang' : 'Contoh: Penerimaan barang di gudang' }}</div>
                        </div>
                        <div id="previewFields"></div>
                        <div class="preview-field mb-0">
                            <div class="preview-label">Prioritas <span class="text-danger">*</span></div>
                            <div class="preview-chips"><span>Urgent</span><span>High</span><span>Medium</span><span>Low</span></div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3 class="card-title">File template</h3></div>
                    <div class="card-body">
                        <p class="small text-muted">File yang diunduh pemohon, diisi, lalu diunggah kembali (mis. template JD). Tombol unduhnya tampil di atas kolom file yang dicentang <b>Tampilkan tombol unduh template</b>.</p>
                        @if ($category->hasTemplate())
                            <div class="d-flex align-items-center gap-2 mb-2 small">
                                <i class="far fa-file-alt flex-shrink-0"></i>
                                <a href="{{ route('document-request.template', $category) }}" class="text-truncate min-w-0">{{ $category->template_name }}</a>
                                <form action="{{ route('document-category.request-form.template', $category) }}" method="POST" class="ml-auto m-0 flex-shrink-0"
                                    data-confirm="Hapus file template? Tombol unduh template tidak tampil lagi.">
                                    @csrf
                                    <input type="hidden" name="remove" value="1">
                                    <button type="submit" class="btn btn-link btn-sm text-danger p-0">Hapus</button>
                                </form>
                            </div>
                        @endif
                        <form action="{{ route('document-category.request-form.template', $category) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <x-file-dropzone name="template" id="templateFile" compact :max-mb="10" :extensions="['doc', 'docx', 'xls', 'xlsx', 'pdf']"
                                types="Word, Excel, atau PDF" required
                                :title="$category->hasTemplate() ? 'Pilih file pengganti' : 'Pilih file template'" />
                            <button type="submit" class="btn btn-default btn-sm mt-2"><i class="fas fa-upload"></i> {{ $category->hasTemplate() ? 'Ganti template' : 'Unggah template' }}</button>
                        </form>
                    </div>
                </div>

                @if ($copySources->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><h3 class="card-title">Salin dari kategori lain</h3></div>
                        <form action="{{ route('document-category.request-form.copy', $category) }}" method="POST" class="card-body"
                            data-confirm="Kolom kategori ini diganti dengan kolom dari kategori yang dipilih. Lanjutkan?">
                            @csrf
                            <div class="input-group">
                                <select name="source" class="custom-select" aria-label="Kategori sumber" required>
                                    <option value="">Pilih kategori</option>
                                    @foreach ($copySources as $source)
                                        <option value="{{ $source->id }}">{{ $source->label() }}</option>
                                    @endforeach
                                </select>
                                <div class="input-group-append"><button type="submit" class="btn btn-default">Salin</button></div>
                            </div>
                        </form>
                    </div>
                @endif

                <details class="card">
                    <summary class="card-header"><h3 class="card-title d-inline">Cara kerja</h3></summary>
                    <div class="card-body small">
                        <ul class="pl-3 mb-0">
                            <li>Klik <i class="fas fa-pen"></i> untuk mengubah kolom, seret <i class="fas fa-grip-vertical"></i> untuk memindah, lalu klik <b>Simpan</b>.</li>
                            <li>Kolom tampil di kartu dokumen form Permintaan Dokumen dan form helpdesk, urut dari atas.</li>
                            <li><b>Kolom inti</b> (Uraian, Sistem/alat, Keterangan, Lampiran, Template terisi) dipakai OD Report dan Dokumen Builder, jadi tipenya tetap. Labelnya boleh diganti atau kolomnya dihapus.</li>
                            <li>Jawaban kolom lain tampil di Permintaan Masuk dan ikut dikirim ke AI Dokumen Builder.</li>
                            <li>Mengubah kolom tidak mengubah pengajuan yang sudah masuk.</li>
                            <li>File maks. {{ App\Models\DocumentRequestField::MAX_MB }} MB per file; pastikan batas unggah server juga cukup.</li>
                        </ul>
                    </div>
                </details>
            </div>
        </div>
    </div>
</section>

<template id="fieldTemplate">
    @include('document-category._request-field', ['index' => '__INDEX__', 'field' => ['type' => 'text', 'required' => false]])
</template>

<style>
    .step-item, .step-fixed { border-bottom: 1px solid var(--ring); }
    .step-summary, .step-fixed { display: flex; align-items: flex-start; gap: .75rem; padding: .85rem 1.25rem; }
    .step-fixed { background: var(--gray-50); }
    .step-drag { flex: 0 0 auto; color: var(--gray-400); cursor: grab; padding: 4px 2px; touch-action: none; user-select: none; }
    .step-item.is-dragging { opacity: .5; }
    .step-item.drop-before { box-shadow: inset 0 3px 0 var(--primary-600); }
    .step-item.drop-after { box-shadow: inset 0 -3px 0 var(--primary-600); }
    .badge-info-soft { background: var(--primary-50); color: var(--primary-700); }
    .request-preview-card .card-body { max-height: 70vh; overflow-y: auto; }
    .preview-field { margin-bottom: .9rem; }
    .preview-label { font-size: .85rem; font-weight: 600; margin-bottom: .25rem; }
    .preview-help { font-size: .75rem; color: var(--gray-500); margin-bottom: .3rem; }
    .preview-input { border: 1px solid var(--ring-input); border-radius: var(--radius-md, 6px); padding: .4rem .6rem; font-size: .8rem; color: var(--gray-400); min-height: 2rem; }
    .preview-input.is-area { min-height: 4rem; }
    .preview-drop { border: 1px dashed var(--ring-input); border-radius: var(--radius-lg); padding: .7rem; text-align: center; font-size: .75rem; color: var(--gray-500); }
    .preview-chips { display: flex; flex-wrap: wrap; gap: .3rem; }
    .preview-chips span { border: 1px solid var(--ring-input); border-radius: 999px; padding: .15rem .6rem; font-size: .75rem; }
    .preview-template { background: var(--primary-50); border-radius: var(--radius-lg); padding: .5rem .6rem; font-size: .75rem; margin-bottom: .4rem; }
    .step-num { flex: 0 0 28px; height: 28px; border-radius: 50%; background: var(--gray-100); color: var(--gray-700); font-size: .8rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
    .step-text { flex: 1 1 auto; min-width: 0; }
    .step-label { font-weight: 600; display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
    .step-label .badge { font-weight: 500; font-size: .7rem; }
    .badge-danger-soft { background: var(--danger-50); color: var(--danger-700); }
    .step-hint { font-size: .85rem; color: var(--gray-500); margin-top: 2px; }
    .step-example { font-size: .8rem; color: var(--gray-500); margin-top: 1px; }
    .step-actions { display: flex; gap: .25rem; flex-shrink: 0; }
    .step-actions .btn { width: 32px; padding-left: 0; padding-right: 0; }
    .step-editor { display: none; margin: 0 1.25rem 1rem 3.7rem; padding: 1rem; background: var(--gray-100); border: 1px solid var(--ring); border-radius: var(--radius-lg); }
    .step-item.is-editing .step-editor { display: block; }
    .step-item.is-editing .step-summary { background: var(--primary-50); }
    .step-item.is-editing [data-edit] { color: var(--on-primary) !important; background: var(--primary-600) !important; border-color: var(--primary-600) !important; }
    .step-field-label { font-size: .8rem; font-weight: 600; margin-bottom: .25rem; }
    .step-add { display: block; width: 100%; padding: .75rem 1.25rem; border: 0; background: none; color: var(--primary-700); font-weight: 600; text-align: left; }
    .step-add:hover:not(:disabled) { background: var(--primary-50); }
    .step-add:disabled { color: var(--gray-400); }
    @media (max-width: 575.98px) {
        .step-summary { flex-wrap: wrap; padding: .85rem 1rem; }
        .step-actions { width: 100%; justify-content: flex-end; }
        .step-editor { margin: 0 1rem 1rem; }
    }
</style>
@endsection

@section('footer')
<script>
    (function () {
        const list = document.getElementById('fieldList');
        const max = {{ App\Models\DocumentRequestField::MAX_FIELDS }};
        const types = @json(App\Models\DocumentRequestField::TYPES);
        const dirtyNote = document.querySelector('[data-dirty-note]');
        let dirty = false;

        function markDirty() {
            if (dirty) return;
            dirty = true;
            dirtyNote.hidden = false;
        }

        function renumber() {
            const rows = [...list.children];
            rows.forEach((row, i) => {
                row.querySelector('[data-row-num]').textContent = i + 1;
                row.querySelector('[data-move="up"]').disabled = i === 0;
                row.querySelector('[data-move="down"]').disabled = i === rows.length - 1;
            });
            document.getElementById('addField').disabled = rows.length >= max;
            document.getElementById('fieldCount').textContent = rows.length + ' Kolom';
        }

        function typeOf(row) {
            return row.querySelector('[data-field="type"]').value;
        }

        // Bagian panel ubah mengikuti tipe jawaban; bagian tipe lain dinonaktifkan supaya tidak ikut tersimpan.
        function syncType(row) {
            const type = typeOf(row);
            row.querySelectorAll('[data-for-type]').forEach(part => {
                const on = part.dataset.forType.split(' ').includes(type);
                part.hidden = !on;
                part.querySelectorAll('input, select, textarea').forEach(input => input.disabled = !on);
            });
        }

        // Ringkasan baris mengikuti isian di panel ubah.
        function refreshSummary(row) {
            const field = name => row.querySelector(`[data-field="${name}"]`);
            const view = name => row.querySelector(`[data-view="${name}"]`);
            const type = typeOf(row);
            const label = field('label').value.trim();
            view('label').textContent = label || 'Kolom baru';
            view('label').classList.toggle('text-muted', !label);
            view('required').hidden = !field('required').checked;
            view('type').textContent = types[type] || type;
            view('help').textContent = field('help').value.trim();
            view('help').hidden = !field('help').value.trim();

            let detail = '';
            if (type === 'choice') {
                const options = field('options').value.split('\n').map(o => o.trim()).filter(Boolean);
                detail = options.slice(0, 6).join(' · ') + (options.length > 6 ? ' · +' + (options.length - 6) + ' lainnya' : '');
            } else if (type === 'file') {
                const groups = [...row.querySelectorAll('[data-field="extensions"]:checked')].map(box => box.dataset.group);
                detail = groups.join(', ') + ' · maks. ' + field('max_mb').value + ' MB · ' + field('max_files').value + ' file'
                    + (field('show_template').checked ? ' · tombol unduh template' : '');
            } else if (type === 'text' || type === 'textarea') {
                const min = field('min_length').value, maxLength = field('max_length').value;
                detail = min || maxLength ? (min ? 'Min. ' + min : '') + (min && maxLength ? ' · ' : '') + (maxLength ? 'maks. ' + maxLength : '') + ' karakter' : '';
            }
            view('detail').textContent = detail;
            view('detail').hidden = !detail;
        }

        // Pratinjau kartu dokumen (meniru form pemohon; teks pengguna disisipkan lewat textContent).
        const preview = document.getElementById('previewFields');
        const hasTemplate = {{ $category->hasTemplate() ? 'true' : 'false' }};
        function el(tag, cls, text) { const node = document.createElement(tag); if (cls) node.className = cls; if (text !== undefined) node.textContent = text; return node; }
        function renderPreview() {
            preview.replaceChildren();
            [...list.children].forEach(row => {
                const field = name => row.querySelector(`[data-field="${name}"]`);
                const type = typeOf(row);
                const box = el('div', 'preview-field');
                const label = el('div', 'preview-label', field('label').value.trim() || 'Kolom baru');
                label.append(' ', field('required').checked ? Object.assign(el('span', 'text-danger', '*')) : el('span', 'text-muted font-weight-normal', '(opsional)'));
                box.append(label);
                const help = field('help').value.trim();
                if (type === 'file' && field('show_template').checked) {
                    const template = el('div', 'preview-template');
                    if (help) template.append(el('div', 'mb-1', help));
                    template.append(el('span', 'btn btn-default btn-xs', hasTemplate ? '⬇ Unduh template' : '⬇ Unduh template (file belum diunggah)'));
                    box.append(template);
                } else if (help) {
                    box.append(el('div', 'preview-help', help));
                }
                const placeholder = row.querySelector('[name$="[placeholder]"]')?.value.trim() || '';
                if (type === 'textarea') box.append(el('div', 'preview-input is-area', placeholder));
                else if (type === 'text') box.append(el('div', 'preview-input', placeholder));
                else if (type === 'date') box.append(el('div', 'preview-input', 'hh/bb/tttt'));
                else if (type === 'choice') {
                    const options = field('options').value.split('\n').map(o => o.trim()).filter(Boolean);
                    if (options.length > 6) box.append(el('div', 'preview-input', 'Pilih... (' + options.length + ' pilihan)'));
                    else { const chips = el('div', 'preview-chips'); options.forEach(o => chips.append(el('span', '', o))); box.append(chips); }
                } else if (type === 'file') {
                    const groups = [...row.querySelectorAll('[data-field="extensions"]:checked')].map(b => b.dataset.group);
                    box.append(el('div', 'preview-drop', 'Klik atau seret file · ' + (groups.join(', ') || 'belum ada jenis file')
                        + ' · maks. ' + field('max_mb').value + ' MB' + (Number(field('max_files').value) > 1 ? ', ' + field('max_files').value + ' file' : '')));
                }
                preview.append(box);
            });
        }

        // Seret baris lewat pegangan untuk mengubah urutan (pointer: mouse dan layar sentuh). Tombol panah tetap ada.
        let dragging = null;
        let target = null;
        function clearMarks() { list.querySelectorAll('.drop-before, .drop-after').forEach(r => r.classList.remove('drop-before', 'drop-after')); }
        list.addEventListener('pointerdown', event => {
            const handle = event.target.closest('[data-drag-handle]');
            if (!handle) return;
            event.preventDefault();
            dragging = handle.closest('[data-row]');
            dragging.classList.add('is-dragging');
            handle.setPointerCapture(event.pointerId);
        });
        list.addEventListener('pointermove', event => {
            if (!dragging) return;
            clearMarks();
            target = [...list.children].find(row => {
                const rect = row.getBoundingClientRect();
                return event.clientY >= rect.top && event.clientY <= rect.bottom;
            }) || null;
            if (!target || target === dragging) { target = null; return; }
            const after = event.clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
            target.classList.add(after ? 'drop-after' : 'drop-before');
        });
        function endDrag() {
            if (!dragging) return;
            if (target) {
                target.classList.contains('drop-after') ? target.after(dragging) : target.before(dragging);
                renumber();
                renderPreview();
                markDirty();
            }
            dragging.classList.remove('is-dragging');
            clearMarks();
            dragging = null;
            target = null;
        }
        list.addEventListener('pointerup', endDrag);
        list.addEventListener('pointercancel', endDrag);

        function edit(row, open) {
            if (open) [...list.children].forEach(other => other !== row && other.classList.remove('is-editing'));
            row.classList.toggle('is-editing', open);
            if (open) row.querySelector('[data-field="label"]').focus();
        }

        document.getElementById('addField').addEventListener('click', () => {
            list.insertAdjacentHTML('beforeend', document.getElementById('fieldTemplate').innerHTML.replaceAll('__INDEX__', 'n' + Date.now()));
            const row = list.lastElementChild;
            syncType(row);
            refreshSummary(row);
            renumber();
            renderPreview();
            edit(row, true);
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            markDirty();
        });

        list.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) return;
            const row = button.closest('[data-row]');

            if (button.hasAttribute('data-edit')) return edit(row, !row.classList.contains('is-editing'));
            if (button.hasAttribute('data-done')) {
                const label = row.querySelector('[data-field="label"]');
                if (!label.value.trim()) { label.reportValidity(); return; }
                return edit(row, false);
            }
            if (button.dataset.move === 'up' && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
            if (button.dataset.move === 'down' && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
            if (button.hasAttribute('data-remove')) {
                if (list.children.length === 1) { alert('Form butuh minimal satu kolom selain judul dan prioritas.'); return; }
                const name = row.querySelector('[data-field="label"]').value.trim();
                if (name) {
                    window.confirmAction(`Hapus kolom "${name}"?`, () => { row.remove(); renumber(); renderPreview(); markDirty(); }, { ok: 'Hapus', danger: true });
                    return;
                }
                row.remove();
            }
            renumber();
            renderPreview();
            markDirty();
        });

        list.addEventListener('input', event => { refreshSummary(event.target.closest('[data-row]')); renderPreview(); markDirty(); });
        list.addEventListener('change', event => {
            const row = event.target.closest('[data-row]');
            if (event.target.matches('[data-field="type"]')) syncType(row);
            refreshSummary(row);
            renderPreview();
            markDirty();
        });

        // Isian tidak valid (label kosong, angka di luar batas) di baris yang tertutup: buka barisnya lalu tunjukkan
        // pesannya. Form memakai novalidate supaya browser tidak diam-diam menolak kirim untuk isian yang tersembunyi.
        document.getElementById('fieldsForm').addEventListener('submit', event => {
            for (const row of list.children) {
                const invalid = [...row.querySelectorAll('input, select, textarea')].find(input => !input.disabled && !input.checkValidity());
                const noTypes = typeOf(row) === 'file' && !row.querySelector('[data-field="extensions"]:checked');
                if (invalid || noTypes) {
                    event.preventDefault();
                    edit(row, true);
                    if (invalid) { invalid.focus(); invalid.reportValidity(); }
                    else { alert('Pilih minimal satu jenis file untuk kolom "' + (row.querySelector('[data-field="label"]').value.trim() || 'Kolom baru') + '".'); }
                    return;
                }
            }
            dirty = false;
        });
        window.addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });

        [...list.children].forEach(row => { syncType(row); refreshSummary(row); });
        renumber();
        renderPreview();
    })();
</script>
@endsection
