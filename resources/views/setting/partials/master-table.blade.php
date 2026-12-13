{{--
    Kartu tabel master data sederhana (Area, Posisi, Tipe Dokumen): satu kolom satu data, kolom yang tampil dipilih
    pengguna. Pencarian, filter, urutan, dan pembagian halaman dijalankan server (App\Support\MasterDataTable).

    $table        turunan MasterDataTable
    $records      hasil $table->rows()
    $routeBase    awalan nama route resource-nya (area, position, dokumentype)
    $noun         sebutan datanya di kalimat (area, posisi, tipe dokumen)
    $panel        selector x-record-panel halaman ini (mis. #areaPanel); Tambah dan Edit membukanya
    $subject      subjek hak aksesnya di PermissionCatalog (Area, Position, DokumenType); tombol Tambah, Edit, dan Hapus
                  hanya tampil untuk yang punya Create/Update/Delete:<subject>
    $emptyIcon, $emptyText, $addLabel   isi tampilan saat belum ada data
--}}
@php
    $columns = $table->columns();
    $canCreate = auth()->user()->can('Create:'.$subject);
    $canUpdate = auth()->user()->can('Update:'.$subject);
    $canDelete = auth()->user()->can('Delete:'.$subject);
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

<x-data-table :name="$table::KEY" :columns="$columns" class="card">
    <div class="card-header filter-toolbar data-table-toolbar">
        <form action="{{ route($routeBase.'.index') }}" method="GET" class="data-table-search m-0" role="search">
            @foreach ($table->searchParams() as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <x-search-field :placeholder="'Cari '.$noun.'...'"
                :clear-url="route($routeBase.'.index', request()->except(['search', 'page']))" />
        </form>
        <div class="data-table-actions">
            <x-data-table.filter-menu :filters="$table->filters()" />
            <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
            <x-data-table.column-menu :columns="$columns" />
        </div>
    </div>
    <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

    <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $records->isEmpty()])>
        <table class="table table-hover mb-0 data-table-grid">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <x-data-table.th :column="$column" />
                    @endforeach
                    <th class="text-right col-sticky-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        @foreach ($columns as $column)
                            @php $key = $column['key']; @endphp
                            @if ($key === 'nama')
                                <td data-col="nama" class="dt-col-primary">
                                    @if ($canUpdate)
                                        <a href="#" class="dt-primary-link dt-truncate" title="{{ $record->name }}" data-record-edit="{{ $panel }}" data-record="{{ json_encode(['id' => $record->id, 'name' => $record->name]) }}">{{ $record->name }}</a>
                                    @else
                                        <span class="dt-primary-text dt-truncate" title="{{ $record->name }}">{{ $record->name }}</span>
                                    @endif
                                </td>
                            @elseif ($table->isCount($key))
                                <td data-col="{{ $key }}" class="dt-num">{{ $table->countOf($record, $key) }}</td>
                            @else
                                <td data-col="{{ $key }}" class="dt-num">{!! $record->created_at ? e($record->created_at->format('d/m/Y H:i')) : $emptyCell !!}</td>
                            @endif
                        @endforeach
                        <td class="text-right text-nowrap col-sticky-end">
                            <div class="d-inline-flex align-items-center gap-1">
                                @if ($canUpdate)
                                    <button type="button" class="btn btn-default btn-xs" data-record-edit="{{ $panel }}" data-record="{{ json_encode(['id' => $record->id, 'name' => $record->name]) }}">Edit</button>
                                @endif
                                @if ($canDelete)
                                    <form action="{{ route($routeBase.'.destroy', $record) }}" method="POST" class="d-inline m-0" data-confirm="{{ 'Hapus '.$noun.' '.$record->name.'?' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-default btn-xs text-danger">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                            <div class="table-empty-sticky">
                                @if ($table->isNarrowed())
                                    <x-empty-state icon="fa-search" title="Tidak ada hasil" :text="'Tidak ada '.$noun.' yang cocok dengan pencarian atau filter ini.'">
                                        <a href="{{ route($routeBase.'.index') }}" class="btn btn-default btn-sm">Tampilkan semua {{ $noun }}</a>
                                    </x-empty-state>
                                @else
                                    <x-empty-state :icon="$emptyIcon" :title="'Belum ada '.$noun" :text="$emptyText">@if ($canCreate)<button type="button" class="btn btn-primary btn-sm" data-record-add="{{ $panel }}">{{ $addLabel }}</button>@endif</x-empty-state>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-data-table.footer :items="$records" :noun="$noun" :table="$table" />
</x-data-table>
