@props(['items', 'noun', 'table'])

{{--
    Bagian bawah x-data-table: "Total N <noun>" di kiri, lalu pilihan jumlah baris per halaman dan nomor halaman di
    kanan. Jumlah baris adalah tautan biasa (dijalankan server) dan diingat per tabel; lihat App\Support\DataTable.
--}}
<div {{ $attributes->class(['card-footer dt-footer']) }}>
    <span class="text-muted small">Total {{ $items->total() }} {{ $noun }}</span>
    <div class="dt-footer-end">
        <div class="dropdown dropup dt-per-page">
            <button type="button" class="btn btn-default btn-sm dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"
                aria-label="Jumlah baris per halaman: {{ $table->perPage() }}">
                {{ $table->perPage() }} baris
            </button>
            <div class="dropdown-menu dropdown-menu-right">
                <h6 class="dropdown-header">Baris per halaman</h6>
                @foreach ($table->perPageOptions() as $option)
                    <a href="{{ $option['url'] }}" @class(['dropdown-item', 'active' => $option['active']]) data-per-page="{{ $option['value'] }}">{{ $option['value'] }} baris</a>
                @endforeach
            </div>
        </div>
        {{ $items->withQueryString()->links('pagination::bootstrap-4') }}
    </div>
</div>
