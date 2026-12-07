@props(['column'])

{{--
    Judul kolom x-data-table: klik untuk mengurutkan naik/turun, menggeser, atau menyembunyikan kolomnya. Kolom yang
    tidak bisa diurutkan hanya punya menu geser/sembunyikan.
--}}
@php
    $sorted = $column['sorted'];
    $sortedLabel = collect($column['sorts'])->firstWhere('direction', $sorted)['label'] ?? null;
    $hasMenu = $column['sorts'] !== [] || ! $column['locked'];
@endphp
<th data-col="{{ $column['key'] }}" @if ($sorted) aria-sort="{{ $sorted === 'asc' ? 'ascending' : 'descending' }}" @endif
    {{ $attributes->class(['dt-th', 'dt-col-primary' => $column['locked']]) }}>
    @if ($hasMenu)
        <div class="dropdown">
            <button type="button" @class(['dt-th-button', 'is-sorted' => $sorted]) data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <i class="{{ $column['icon'] }} dt-th-icon" aria-hidden="true"></i>
                <span>{{ $column['label'] }}</span>
                @if ($sorted)
                    <i class="fas fa-arrow-{{ $sorted === 'asc' ? 'up' : 'down' }} dt-th-sort" aria-hidden="true"></i>
                    <span class="sr-only">(diurutkan {{ $sortedLabel }})</span>
                @endif
            </button>
            <div class="dropdown-menu dt-th-menu">
                @foreach ($column['sorts'] as $sort)
                    <a href="{{ $sort['url'] }}" @class(['dropdown-item', 'active' => $sort['active']])>
                        <i class="fas fa-arrow-{{ $sort['direction'] === 'asc' ? 'up' : 'down' }}" aria-hidden="true"></i> {{ $sort['label'] }}
                    </a>
                @endforeach
                @unless ($column['locked'])
                    @if ($column['sorts'] !== [])
                        <div class="dropdown-divider"></div>
                    @endif
                    <button type="button" class="dropdown-item" data-dt-action="left" data-dt-key="{{ $column['key'] }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Geser ke kiri</button>
                    <button type="button" class="dropdown-item" data-dt-action="right" data-dt-key="{{ $column['key'] }}"><i class="fas fa-arrow-right" aria-hidden="true"></i> Geser ke kanan</button>
                    <button type="button" class="dropdown-item" data-dt-action="hide" data-dt-key="{{ $column['key'] }}"><i class="fas fa-eye-slash" aria-hidden="true"></i> Sembunyikan kolom</button>
                @endunless
            </div>
        </div>
    @else
        <span class="dt-th-button dt-th-static">
            <i class="{{ $column['icon'] }} dt-th-icon" aria-hidden="true"></i>
            <span>{{ $column['label'] }}</span>
        </span>
    @endif
</th>
