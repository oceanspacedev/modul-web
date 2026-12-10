@props(['tabs', 'label' => 'Tampilan daftar'])

{{--
    Tab di bagian atas kartu tabel: memilah daftar menurut status (dengan jumlah datanya) atau berpindah tampilan
    seperti Arsip dan Terhapus. Letakkan sebagai anak pertama x-data-table, di atas toolbar.

    `tabs`: list ['key', 'label', 'url', 'active', 'count' (opsional), 'icon' (opsional)].

    Usage:
    <x-data-table.tabs :tabs="[
        ['key' => 'semua', 'label' => 'Semua', 'url' => $table->statusUrl(null), 'active' => true, 'count' => 12],
    ]" />
--}}
<nav {{ $attributes->class('dt-tabs') }} aria-label="{{ $label }}">
    @foreach ($tabs as $tab)
        <a href="{{ $tab['url'] }}" @class(['dt-tab', 'active' => $tab['active']]) data-tab="{{ $tab['key'] }}" data-count="{{ $tab['count'] ?? '' }}"
            @if ($tab['active']) aria-current="page" @endif>
            @isset($tab['icon'])<i class="{{ $tab['icon'] }}" aria-hidden="true"></i>@endisset
            <span>{{ $tab['label'] }}</span>
            @isset($tab['count'])<span class="dt-tab-count">{{ number_format($tab['count'], 0, ',', '.') }}</span>@endisset
        </a>
    @endforeach
</nav>
