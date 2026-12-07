@props(['chips', 'resetUrl'])

{{-- Filter dan urutan yang sedang aktif di x-data-table, masing-masing bisa dilepas; tidak tampil bila tidak ada. --}}
@if ($chips)
    <div class="dt-chips">
        @foreach ($chips as $chip)
            <span class="dt-chip">
                <i class="{{ $chip['icon'] }} dt-chip-icon" aria-hidden="true"></i>
                <span class="dt-chip-label">{{ $chip['label'] }}:</span>
                <span class="dt-chip-value">{{ $chip['value'] }}</span>
                <a href="{{ $chip['url'] }}" class="dt-chip-remove" title="Lepas" aria-label="Lepas {{ Str::lower($chip['label']) }} {{ $chip['value'] }}"><i class="fas fa-times" aria-hidden="true"></i></a>
            </span>
        @endforeach
        @if (count($chips) > 1)
            <a href="{{ $resetUrl }}" class="dt-chips-reset">Lepas semua</a>
        @endif
    </div>
@endif
