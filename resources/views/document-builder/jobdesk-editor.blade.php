@extends('layout.main_template')
@use('App\Models\DocumentDraft')
@use('App\Support\DocumentBuilderContent')
@use('App\Support\JobDescription')
@use('App\Support\StorageUrl')
@use('Illuminate\Support\HtmlString')

{{--
    Editor Job Description langsung di kertas A4, sekaligus pratinjau dan halaman cetaknya. Kertas digambar dari
    App\Support\JobDescription ($jd), sama dengan file Word. public/jobdesk-editor.js mengatur suntingan dan saat Simpan
    menyusun isian form update dari kertas, jadi validasi tetap di server. Saat dicetak, kop di <thead> berulang di setiap
    halaman dan nomor halaman ada di margin bawah (@page).
--}}
@php
    // Margin cetak (mm), dipakai @page dan perkiraan jumlah halaman di layar.
    $margin = ['top' => 10, 'side' => 20, 'bottom' => 16];

    // Istilah asing ditulis miring; setiap potongan tetap di-escape.
    $terms = fn (string $text) => new HtmlString(collect($jd->runs($text))
        ->map(fn (array $run) => $run['italic'] ? '<em>'.e($run['text']).'</em>' : e($run['text']))
        ->implode(''));

    // Isian satu baris di kertas: nama field form update, label untuk pembaca layar dan teks contoh, lalu tempat pesan error.
    $field = function (string $name, string $label, string $value, bool $withTerms = false, string $placeholder = '') use ($terms, $errors) {
        $error = $errors->first(str_replace(['[', ']'], ['.', ''], $name));
        // Penanda tangan yang kosong dicetak kosong supaya bisa ditulis tangan; isian lain dicetak "-".
        $dash = ! Str::startsWith($name, array_keys(DocumentDraft::SIGNERS));

        return new HtmlString('<div data-field="'.e($name).'" contenteditable="plaintext-only"'.($dash ? ' data-dash' : '').' aria-label="'.e($label).'"'
            .' data-placeholder="'.e($placeholder ?: $label).'"'.($withTerms ? ' data-terms' : '').($name === 'effective_date' ? ' data-date' : '')
            .($error ? ' aria-invalid="true"' : '').'>'.($withTerms ? $terms($value) : e($value)).'</div>'
            .'<div class="jd-error no-print" data-error-for="'.e($name).'"'.($error ? '' : ' hidden').'>'.e($error).'</div>');
    };

    $lists = collect($jd->categories)->pluck('label', 'key')
        ->merge(collect($jd->qualifications)->whereNotNull('list')->pluck('label', 'list'));
    $config = [
        'duties' => collect($jd->categories)->where('leader_only', false)->pluck('key')->values(),
        'lists' => $lists,
        'terms' => $jd->foreignTerms,
        'termPattern' => JobDescription::TERM_PATTERN,
        'logo' => $jd->logoPath ? StorageUrl::for($jd->logoPath) : null,
        'pageHeight' => (int) round((297 - $margin['top'] - $margin['bottom']) * 96 / 25.4),
        'fileName' => $draft->fileBaseName(),
        'limits' => ['items' => DocumentBuilderContent::MAX_ITEMS, 'point' => DocumentBuilderContent::MAX_POINT, 'text' => DocumentBuilderContent::MAX_TEXT],
        // Simpan ditolak server: kertas berisi suntingan yang belum tersimpan.
        'unsaved' => session()->hasOldInput(),
        'messages' => [
            'select' => 'Blok kata yang mau dimiringkan atau ditegakkan dulu.',
            'date' => 'Tulis tanggal sebagai dd/mm/yyyy, mis. 31/12/2026.',
            'noDate' => 'Tanggal ini tidak ada di kalender.',
            'removed' => 'Poin dihapus. Klik Urungkan bila keliru.',
            'authority' => 'Isi poin Wewenang, atau kembalikan level ke Staff.',
            'title' => 'Nama jabatan wajib diisi.',
            'unsaved' => 'Belum disimpan',
            'word' => 'Disimpan, Word diunduh.',
            'long' => ':name berisi :count karakter, maksimal :max. Ringkas dulu atau pecah jadi beberapa poin.',
            'many' => ':name berisi :count poin, maksimal :max. Gabungkan atau hapus sebagian.',
            'terms' => 'Kata miring sudah :max, tidak bisa ditambah lagi.',
        ],
    ];
    $point = ['text' => '', 'list' => '', 'number' => null, 'span' => 0, 'label' => '', 'category' => ''];
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header :title="$draft->title" subtitle="Klik teks di kertas untuk mengubah, memindah, atau menghapus poin"
            :breadcrumbs="['Dokumen Builder' => route('document-builder.index'), 'Edit' => null]">
            @include('document-builder._request-badge')
            <x-slot:actions>
                <a href="{{ route('document-builder.answers', $draft) }}" class="btn btn-default"><i class="fas fa-magic"></i> Susun Ulang</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <form action="{{ route('document-builder.update', $draft) }}" method="POST" enctype="multipart/form-data" class="jd-editor" data-jd-editor data-native-select>
            @csrf
            @method('PUT')
            <input type="file" name="logo" class="d-none" accept=".png,.jpg,.jpeg,image/png,image/jpeg" data-logo-input>
            <input type="hidden" name="remove_logo" value="0" data-logo-remove>
            {{-- Penanda halaman ini dan simpanan terakhir saat dibuka, lihat DocumentBuilderController::isStaleEditor(). --}}
            <input type="hidden" name="edit_token" value="{{ Str::random(20) }}">
            <input type="hidden" name="opened_token" value="{{ $draft->edit_token }}">

            <div class="jd-toolbar no-print" role="toolbar" aria-label="Alat dokumen">
                <button type="button" class="btn btn-default btn-sm" data-undo title="Urungkan (Ctrl+Z)" aria-label="Urungkan" disabled><i class="fas fa-undo"></i></button>
                <button type="button" class="btn btn-default btn-sm" data-redo title="Ulangi (Ctrl+Y)" aria-label="Ulangi" disabled><i class="fas fa-redo"></i></button>
                <span class="jd-sep" aria-hidden="true"></span>
                <button type="button" class="btn btn-default btn-sm" data-italic title="Miringkan atau tegakkan kata yang diblok di semua tempat"><i class="fas fa-italic"></i> Miring</button>
                <span class="jd-sep" aria-hidden="true"></span>
                <select name="is_leader" class="custom-select custom-select-sm jd-level" aria-label="Level jabatan" data-level>
                    <option value="0" @selected(! $jd->isLeader)>Staff / Non-Leader</option>
                    <option value="1" @selected($jd->isLeader)>Leader ke atas</option>
                </select>
                <span class="jd-sep" aria-hidden="true"></span>
                <span class="jd-pages" title="Perkiraan jumlah halaman"><span data-page-total>1</span> hal</span>
                <span class="jd-zoom d-none d-lg-inline-flex">
                    <button type="button" class="btn btn-default btn-sm" data-zoom="-10" title="Perkecil" aria-label="Perkecil"><i class="fas fa-minus"></i></button>
                    <span class="jd-zoom-value" data-zoom-value>100%</span>
                    <button type="button" class="btn btn-default btn-sm" data-zoom="10" title="Perbesar" aria-label="Perbesar"><i class="fas fa-plus"></i></button>
                </span>
                <span class="jd-sep" aria-hidden="true"></span>
                <span class="jd-status" data-status role="status"></span>
                <button type="submit" class="btn btn-primary btn-sm"><i class="far fa-save"></i> Simpan</button>
                <button type="submit" name="after" value="word" class="btn btn-default btn-sm" title="Simpan lalu unduh Word"><i class="far fa-file-word"></i> Word</button>
                <button type="button" class="btn btn-default btn-sm" data-print title="Cetak atau simpan sebagai PDF"><i class="far fa-file-pdf"></i> PDF</button>
            </div>

            <div class="jd-save-error alert alert-danger no-print" role="alert" data-save-error hidden></div>

            <div class="jd-desk" data-desk>
                <div class="jd-stage" data-stage>
                    {{-- theme-light: kertas tetap putih dengan teks gelap walau tampilan sedang mode gelap. --}}
                    <article class="jd-paper theme-light" spellcheck="false" data-paper>
                        <table class="jd-print">
                            <thead>
                                <tr><td>
                                    <table class="jd-head">
                                        <tr>
                                            <td rowspan="4" class="jd-head-logo">
                                                <button type="button" class="jd-logo" title="Pilih logo kop" aria-label="Pilih logo kop" data-logo-pick><img src="{{ $config['logo'] }}" alt="Logo" data-logo-img @unless ($config['logo']) hidden @endunless><span class="jd-logo-empty" data-logo-empty @if ($config['logo']) hidden @endif>Logo</span></button>
                                                <button type="button" class="jd-logo-clear no-print" data-logo-clear @unless ($config['logo']) hidden @endunless>Hapus logo</button>
                                            </td>
                                            <td rowspan="2" class="jd-head-company">{{ $field('company', 'Badan usaha', $jd->company) }}</td>
                                            <td class="jd-head-label">Nomor</td>
                                            <td class="jd-head-value">{{ $field('document_number', 'Nomor dokumen', $jd->number, placeholder: '000/JD-...') }}</td>
                                        </tr>
                                        <tr>
                                            <td class="jd-head-label">Revisi</td>
                                            <td class="jd-head-value">{{ $field('revision', 'Revisi', $jd->revision, placeholder: '00') }}</td>
                                        </tr>
                                        <tr>
                                            <td rowspan="2" class="jd-head-title"><em>JOB DESCRIPTION</em><br>(<span data-mirror="title" data-dash>{{ $jd->position }}</span>)</td>
                                            <td class="jd-head-label">Berlaku Tanggal</td>
                                            <td class="jd-head-value">{{ $field('effective_date', 'Tanggal berlaku', $jd->effectiveDate, placeholder: 'dd/mm/yyyy') }}</td>
                                        </tr>
                                        <tr class="jd-head-page">
                                            <td class="jd-head-label">Halaman</td>
                                            <td class="jd-head-value">1 dari <span data-page-total>1</span></td>
                                        </tr>
                                    </table>
                                </td></tr>
                            </thead>
                            <tbody>
                                <tr><td>
                                    <h2 class="jd-heading" data-heading><span data-letter>{{ $jd->headings['identity']['letter'] }}</span>.&nbsp;&nbsp;{{ $jd->headings['identity']['title'] }}</h2>
                                    <table class="jd-rows">
                                        @foreach ($jd->identity as $row)
                                            <tr>
                                                <td class="jd-no">{{ $row['number'] }}</td>
                                                <td class="jd-label {{ $row['indent'] ? 'jd-indent' : '' }}">{{ $row['label'] }}</td>
                                                <td class="jd-colon">{{ $row['value'] === null ? '' : ':' }}</td>
                                                <td>@if ($row['field']){{ $field($row['field'], Str::ucfirst(preg_replace('/^[a-z]\. /', '', $row['label'])), $row['value'], $row['terms']) }}@endif</td>
                                            </tr>
                                        @endforeach
                                    </table>

                                    <h2 class="jd-heading" data-heading><span data-letter>{{ $jd->headings['summary']['letter'] }}</span>.&nbsp;&nbsp;{{ $jd->headings['summary']['title'] }}</h2>
                                    <div class="jd-summary">{{ $field('content[summary]', 'Ringkasan pekerjaan', $jd->summary, true, 'Bertanggung jawab melakukan ...') }}</div>

                                    <h2 class="jd-heading" data-heading><span data-letter>{{ $jd->headings['duties']['letter'] }}</span>.&nbsp;&nbsp;{{ $jd->headings['duties']['title'] }}</h2>
                                    <table class="jd-duties">
                                        <thead>
                                            <tr><th class="jd-duty-no">NO</th><th>TANGGUNG JAWAB</th><th class="jd-duty-category">KATEGORI</th></tr>
                                        </thead>
                                        <tbody data-duties data-kind="row">
                                            @foreach ($jd->duties as $duty)
                                                @include('document-builder._jobdesk-point', ['kind' => 'row', 'list' => $duty['key'], 'text' => $duty['text'], 'number' => $duty['number'], 'span' => $duty['span'], 'label' => $lists[$duty['key']], 'category' => $duty['category']])
                                            @endforeach
                                        </tbody>
                                    </table>

                                    <section data-leader-only @unless ($jd->isLeader) hidden @endunless>
                                        <h2 class="jd-heading" data-heading><span data-letter>{{ $jd->headings['authority']['letter'] }}</span>.&nbsp;&nbsp;{{ $jd->headings['authority']['title'] }}</h2>
                                        <ol class="jd-points" data-points="authority" data-kind="numbered">
                                            @foreach ($jd->authority as $i => $text)
                                                @include('document-builder._jobdesk-point', [...$point, 'kind' => 'numbered', 'list' => 'authority', 'text' => $text, 'number' => $i + 1, 'label' => $lists['authority']])
                                            @endforeach
                                        </ol>
                                    </section>

                                    <h2 class="jd-heading" data-heading><span data-letter>{{ $jd->headings['qualifications']['letter'] }}</span>.&nbsp;&nbsp;{{ $jd->headings['qualifications']['title'] }}</h2>
                                    @foreach ($jd->qualifications as $row)
                                        <table class="jd-rows">
                                            <tr>
                                                <td class="jd-no">{{ $row['number'] }}</td>
                                                <td class="jd-label">@if ($row['italic'])<em>{{ $row['label'] }}</em>@else{{ $row['label'] }}@endif</td>
                                                <td class="jd-colon">:</td>
                                                <td>@if ($row['field']){{ $field($row['field'], $row['label'], $row['value'], true) }}@endif</td>
                                            </tr>
                                        </table>
                                        @if ($row['list'])
                                            <ul class="jd-points jd-bullets" data-points="{{ $row['list'] }}" data-kind="bullet">
                                                @foreach ($row['points'] as $i => $text)
                                                    @include('document-builder._jobdesk-point', [...$point, 'kind' => 'bullet', 'list' => $row['list'], 'text' => $text, 'number' => $i + 1, 'label' => $row['label']])
                                                @endforeach
                                            </ul>
                                        @endif
                                    @endforeach

                                    <table class="jd-sign">
                                        <tr>
                                            @foreach ($jd->signers as $signer)
                                                <td>
                                                    <div>{{ $signer['label'] }}</div>
                                                    <div class="jd-sign-title">{{ $field($signer['title_field'], 'Jabatan '.Str::lower(rtrim($signer['label'], ',')), $signer['title'], placeholder: 'Jabatan') }}</div>
                                                    <div class="jd-sign-space"></div>
                                                    <div>{{ $field($signer['person_field'], 'Nama '.Str::lower(rtrim($signer['label'], ',')), $signer['person'], placeholder: 'Nama') }}</div>
                                                </td>
                                                @if ($loop->first)<td class="jd-sign-gap"></td>@endif
                                            @endforeach
                                        </tr>
                                    </table>
                                </td></tr>
                            </tbody>
                        </table>
                    </article>
                </div>

                <div class="jd-pointbar no-print" role="toolbar" aria-label="Atur poin" data-pointbar hidden>
                    <select class="custom-select custom-select-sm" aria-label="Kategori poin" data-bar-category>
                        @foreach ($jd->categories as $category)
                            <option value="{{ $category['key'] }}" @if ($category['leader_only']) data-leader-only @endif>{{ $category['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="btn btn-default btn-xs" data-action="up" title="Naik" aria-label="Naik"><i class="fas fa-arrow-up"></i></button>
                    <button type="button" class="btn btn-default btn-xs" data-action="down" title="Turun" aria-label="Turun"><i class="fas fa-arrow-down"></i></button>
                    <button type="button" class="btn btn-default btn-xs" data-action="add" title="Tambah poin di bawahnya" aria-label="Tambah poin"><i class="fas fa-plus"></i></button>
                    <button type="button" class="btn btn-default btn-xs" data-action="remove" title="Hapus poin" aria-label="Hapus poin"><i class="far fa-trash-alt"></i></button>
                </div>
            </div>

            <template data-template="row">@include('document-builder._jobdesk-point', [...$point, 'kind' => 'row'])</template>
            <template data-template="numbered">@include('document-builder._jobdesk-point', [...$point, 'kind' => 'numbered'])</template>
            <template data-template="bullet">@include('document-builder._jobdesk-point', [...$point, 'kind' => 'bullet'])</template>
            <script type="application/json" data-editor-config>@json($config)</script>
        </form>
    </div>
</section>

<style>
    .jd-toolbar { position: sticky; top: var(--topbar-height, 57px); z-index: 20; display: flex; align-items: center; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none;
        max-width: 860px; margin: 0 auto .75rem; padding: .375rem .5rem; background: var(--surface); border: 1px solid var(--gray-200); border-radius: var(--radius-lg); box-shadow: var(--shadow-xs); }
    .jd-toolbar > * { flex-shrink: 0; }
    .jd-toolbar .btn { white-space: nowrap; }
    .jd-sep { width: 1px; height: 1.25rem; background: var(--gray-200); margin: 0 .25rem; }
    /* app.css memberi semua .custom-select lebar penuh dan tinggi 38px; di toolbar disamakan dengan .btn-sm. */
    .jd-toolbar .jd-level { width: auto !important; height: 32px !important; padding: .25rem 1.75rem .25rem .625rem !important; font-size: .8125rem !important; }
    .jd-pages, .jd-zoom-value, .jd-status { font-size: .75rem; color: var(--gray-600); font-variant-numeric: tabular-nums; white-space: nowrap; }
    .jd-zoom { align-items: center; gap: .125rem; }
    .jd-zoom-value { min-width: 2.75rem; text-align: center; }
    /* Pesan panjang turun baris, bukan mendorong Word dan PDF keluar toolbar. */
    .jd-toolbar .jd-status { flex: 1 1 0; min-width: 8rem; padding: 0 .25rem; white-space: normal; line-height: 1.25; text-align: right; }

    .jd-save-error { position: sticky; top: calc(var(--topbar-height, 57px) + 54px); z-index: 19; max-width: 860px; margin: 0 auto .75rem; }
    .jd-save-error[hidden] { display: none; }

    /* HP: Simpan, Word, dan PDF di baris pertama supaya selalu terlihat; alat lainnya di baris kedua. */
    @media (max-width: 767.98px) {
        .jd-toolbar { flex-wrap: wrap; overflow: visible; }
        .jd-toolbar::before { content: ""; order: -1; flex-basis: 100%; }
        .jd-toolbar .jd-status, .jd-toolbar [type="submit"], .jd-toolbar [data-print] { order: -2; }
        .jd-toolbar .jd-status { min-width: 0; text-align: left; }
        .jd-toolbar .jd-sep { display: none; }
        .jd-save-error { top: calc(var(--topbar-height, 57px) + 96px); }
    }

    .jd-desk { position: relative; }
    .jd-stage { container: jd / inline-size; padding-bottom: 2rem; }
    @media (min-width: 992px) { .jd-stage { zoom: var(--jd-zoom, 1); } }
    .jd-probe { position: absolute; left: -10000px; top: 0; width: 794px; visibility: hidden; pointer-events: none; container: jd / inline-size; }

    .jd-paper { box-sizing: border-box; width: 100%; max-width: 794px; margin: 0 auto; padding: {{ $margin['top'] }}mm {{ $margin['side'] }}mm {{ $margin['bottom'] }}mm; background: #fff; color: #000;
        box-shadow: 0 1px 6px rgba(0, 0, 0, .12); font-family: "Arial Narrow", Arial, sans-serif; font-size: 12pt; line-height: 1.3; overflow-wrap: anywhere; }
    @media screen { [data-theme="dark"] .jd-paper { box-shadow: 0 1px 6px rgba(0, 0, 0, .5); } }
    .jd-paper table { width: 100%; border-collapse: collapse; }
    .jd-print > thead > tr > td, .jd-print > tbody > tr > td { padding: 0; vertical-align: top; }
    .jd-head { table-layout: fixed; margin-bottom: 1rem; }
    .jd-head td { border: 1px solid #000; padding: .2rem .45rem; vertical-align: middle; }
    .jd-head-logo { width: 20%; text-align: center; position: relative; }
    .jd-head-company, .jd-head-title { width: 46%; text-align: center; font-weight: 700; }
    .jd-head-label, .jd-head-value { width: 17%; }
    .jd-logo { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 54px; padding: 0; border: 0; background: none; color: inherit; cursor: pointer; }
    .jd-logo img { max-width: 100%; max-height: 54px; object-fit: contain; }
    .jd-logo-empty { color: #a1a1aa; }
    .jd-logo-clear { position: absolute; left: 50%; bottom: 2px; transform: translateX(-50%); padding: 0 .3rem; border: 0; border-radius: 4px; background: rgba(255, 255, 255, .9); color: #b91c1c; font-size: 9px; line-height: 1.5; white-space: nowrap; }
    .jd-heading { font-family: inherit; font-size: 1em; font-weight: 700; margin: 1rem 0 .35rem; break-after: avoid; }
    .jd-rows { table-layout: fixed; }
    .jd-rows td { padding: .05rem .25rem; vertical-align: top; }
    .jd-no { width: 5%; padding-left: .9rem !important; white-space: nowrap; }
    .jd-label { width: 34%; }
    .jd-indent { padding-left: 1rem !important; }
    .jd-colon { width: 3%; text-align: center; }
    .jd-summary { margin: 0 0 .5rem .9rem; text-align: justify; }
    .jd-duties { table-layout: fixed; }
    .jd-duties th, .jd-duties td { border: 1px solid #000; padding: .3rem .45rem; }
    .jd-duties th { text-align: center; font-weight: 700; }
    .jd-duties tr { break-inside: avoid; }
    .jd-duty-no { width: 6.5%; vertical-align: top; }
    .jd-duty-text { text-align: justify; vertical-align: top; }
    .jd-duty-category { width: 17%; text-align: center; vertical-align: middle; }
    .jd-points { list-style: none; margin: 0 0 .5rem; padding: 0 0 0 1.3rem; }
    .jd-points li { display: flex; gap: .35rem; margin-bottom: .1rem; }
    .jd-points .jd-point-text { flex: 1 1 auto; min-width: 0; text-align: justify; }
    .jd-num { flex: 0 0 1.4rem; }
    .jd-bullets { padding-left: 2.9rem; }
    .jd-bullet { flex: 0 0 1rem; font-size: 9pt; line-height: 1.75; }
    .jd-sign { table-layout: fixed; margin-top: 1.5rem; break-inside: avoid; }
    .jd-sign td { width: 42%; text-align: center; vertical-align: top; }
    .jd-sign .jd-sign-gap { width: 16%; }
    .jd-sign-title { font-style: italic; }
    .jd-sign-space { height: 4.5rem; }

    /* Isian di kertas: tanda saat disorot dan disunting, teks contoh untuk yang kosong. Tidak ikut tercetak. */
    .jd-paper [contenteditable] { outline: none; border-radius: 2px; cursor: text; }
    .jd-paper [data-field] { min-height: 1.3em; }
    .jd-error { color: var(--danger-600); font-size: 9pt; font-weight: 400; font-style: normal; text-align: left; }
    @media screen {
        .jd-paper [contenteditable]:hover { background: var(--gray-50); }
        .jd-paper [contenteditable]:focus { background: var(--warning-50); box-shadow: 0 0 0 2px var(--warning-50); }
        .jd-paper [aria-invalid="true"] { box-shadow: inset 0 -2px 0 var(--danger-600); }
        .jd-paper [data-placeholder]:empty::before { content: attr(data-placeholder); color: #a1a1aa; font-style: italic; font-weight: 400; pointer-events: none; }
    }

    .jd-pointbar { position: absolute; top: 0; left: 0; z-index: 15; display: flex; align-items: center; gap: 2px; padding: 3px; background: var(--surface-raised); border: 1px solid var(--gray-200); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
    .jd-pointbar[hidden], .jd-pointbar [hidden] { display: none !important; }
    .jd-pointbar .custom-select { width: 8.5rem !important; height: 26px !important; padding: 0 1.5rem 0 .5rem !important; font-size: .75rem !important; }
    .jd-pointbar .btn { width: 26px; height: 26px; padding: 0; }

    /* HP: kertas mengikuti lebar layar dengan huruf lebih kecil; perkiraan halaman tetap diukur pada lebar A4. */
    @container jd (max-width: 640px) {
        .jd-paper { padding: 5mm 4mm 8mm; font-size: 10pt; line-height: 1.4; }
        .jd-head { font-size: 8pt; }
        .jd-head td { padding: .15rem .25rem; }
        .jd-logo { min-height: 40px; }
        .jd-no { width: 8%; padding-left: .25rem !important; }
        .jd-label { width: 36%; }
        .jd-summary { margin-left: .25rem; }
        .jd-duty-no { width: 11%; padding-left: .25rem !important; padding-right: .25rem !important; }
        .jd-duty-category { width: 24%; padding-left: .2rem !important; padding-right: .2rem !important; }
        .jd-points { padding-left: .5rem; }
        .jd-bullets { padding-left: 1.5rem; }
        .jd-sign-space { height: 3rem; }
    }

    @media print {
        @page { size: A4; margin: {{ $margin['top'] }}mm {{ $margin['side'] }}mm {{ $margin['bottom'] }}mm; @bottom-right { content: "Halaman " counter(page) " dari " counter(pages); font-family: "Arial Narrow", Arial, sans-serif; font-size: 9pt; } }
        /* Halaman ini memang untuk dicetak: app.css menyembunyikan aplikasi, Bootstrap memaksa lebar 992px. */
        body.sidebar-mini { display: block; min-width: 0 !important; }
        .content-wrapper > .content, .content > .container-fluid { padding: 0 !important; }
        .main-sidebar, .main-header, .main-footer, .content-header, .no-print, .flash-stack { display: none !important; }
        .content-wrapper { margin-left: 0 !important; background: #fff !important; padding: 0 !important; }
        .jd-stage { zoom: 1 !important; padding: 0; }
        .jd-paper { box-shadow: none; padding: 0; max-width: none; margin: 0; }
        /* Nomor halaman asli ada di margin bawah. */
        .jd-head-page, .jd-logo-empty { display: none; }
        /* Gambar di dalam <button> hanya tercetak di halaman pertama; tanpa kotak tombol, logo ikut berulang di kop. */
        .jd-logo { display: contents; }
        .jd-paper [data-dash]:empty::before { content: "-"; }
    }
</style>
@endsection

@section('footer')
<script src="{{ asset('jobdesk-editor.js') }}?v={{ filemtime(public_path('jobdesk-editor.js')) }}"></script>
@endsection
