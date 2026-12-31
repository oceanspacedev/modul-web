{{--
    Satu poin di kertas jobdesk, untuk isi awal maupun <template> yang digandakan public/jobdesk-editor.js. Tanpa spasi
    di dalam elemen yang bisa diedit supaya :empty (teks contoh) tetap berlaku.
    $kind: row (baris tabel tugas), numbered (Wewenang), bullet (kualifikasi). Nomor dan aria-label dihitung ulang skrip.
--}}
@php
    $text ??= '';
    $list ??= '';
    $editable = 'data-text data-terms contenteditable="plaintext-only" data-placeholder="Tulis poin" aria-label="'.e(trim(($label ?? '').' '.($number ?? ''))).'"';
@endphp
@if ($kind === 'row')
    <tr data-point data-list="{{ $list }}"><td class="jd-duty-no" data-num>{{ isset($number) ? $number.'.' : '' }}</td><td class="jd-duty-text" {!! $editable !!}>{!! $terms($text) !!}</td>@if (($span ?? 0) > 0)<td class="jd-duty-category" rowspan="{{ $span }}" data-category-cell>{{ $category }}</td>@endif</tr>
@else
    <li data-point data-list="{{ $list }}">@if ($kind === 'numbered')<span class="jd-num" data-num>{{ isset($number) ? $number.'.' : '' }}</span>@else<span class="jd-bullet" aria-hidden="true">●</span>@endif<span class="jd-point-text" {!! $editable !!}>{!! $terms($text) !!}</span></li>
@endif
