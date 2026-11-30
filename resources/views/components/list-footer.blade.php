@props(['items', 'noun'])

{{-- Bagian bawah kartu daftar: "Total N <noun>" di kiri, nomor halaman di kanan (filter di URL ikut terbawa).
     Menerima paginator maupun koleksi biasa (tanpa nomor halaman). --}}
@php
    $paginated = $items instanceof \Illuminate\Contracts\Pagination\Paginator;
    $total = $items instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $items->total() : $items->count();
@endphp

<div {{ $attributes->class(['card-footer d-flex justify-content-between align-items-center flex-wrap gap-2']) }}>
    <span class="text-muted small">Total {{ $total }} {{ $noun }}</span>
    @if ($paginated)
        {{ $items->withQueryString()->links('pagination::bootstrap-4') }}
    @endif
</div>
