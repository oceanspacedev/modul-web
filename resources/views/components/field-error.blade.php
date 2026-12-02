@props(['name'])

{{-- Pesan validasi di bawah satu kolom. Nama array (role_id[], quiz[mode]) dibaca sebagai kunci titik (role_id, quiz.mode);
     error per isi array (role_id.0) ikut ditampilkan. Selalu terlihat (d-block) supaya tetap muncul di bawah Select2 dan dropzone. --}}
@php
    $key = trim(preg_replace('/\]?\[/', '.', str_replace('[]', '', $name)), '.]');
    $message = $errors->first($key) ?: $errors->first($key.'.*');
@endphp

@if ($message)
    <div {{ $attributes->class(['invalid-feedback', 'd-block']) }}>{{ $message }}</div>
@endif
