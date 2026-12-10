@extends('layout.main_template')

{{-- Daftar Permintaan Masuk: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\OdRequestTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Permintaan Masuk" subtitle="Pengajuan dokumen dari karyawan" eyebrow="Dokumen">
            <x-slot:actions>
                @if (Route::has('od-report.export'))
                    <form action="{{ route('od-report.export') }}" method="POST" class="m-0">
                        @csrf
                        <input type="hidden" name="type" value="requests">
                        <button type="submit" class="btn btn-default"><i class="fas fa-file-excel"></i> Ekspor .xlsx</button>
                    </form>
                @endif
                <a href="{{ route('document-request.create') }}" class="btn btn-default" target="_blank"><i class="fas fa-external-link-alt"></i> Form publik</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <div class="row">
            @foreach ([['Total', $stats['total']], ['Belum dimulai', $stats['new']], ['Sedang berjalan', $stats['running']], ['Selesai', $stats['finished']]] as [$label, $value])
                <div class="col-6 col-xl-3 mb-3">
                    <div class="stat-tile h-100">
                        <div class="min-w-0">
                            <p class="stat-tile-label">{{ $label }}</p>
                            <p class="stat-tile-value">{{ $value }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <x-data-table :name="App\Support\OdRequestTable::KEY" :columns="$columns" class="card">
            <div class="card-header filter-toolbar data-table-toolbar">
                <form action="{{ route('od-report.requests.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari kode, nama, proses..."
                        :clear-url="route('od-report.requests.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $requests->isEmpty()])>
                <table class="table table-hover mb-0 data-table-grid">
                    <thead>
                        <tr>
                            @foreach ($columns as $column)
                                <x-data-table.th :column="$column" />
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($requests as $request)
                            @php
                                $stage = $request->stage();
                                $priority = $request->topPriority();
                                $progress = $request->progress();
                                $titles = $request->processes->pluck('title');
                            @endphp
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                        $text = match ($key) {
                                            'pemohon' => $request->nama,
                                            'jabatan', 'divisi', 'departemen', 'badan_usaha', 'atasan', 'catatan_admin' => $request->getAttribute($key),
                                            'pic' => $request->picNames(),
                                            'tiket_helpdesk' => $request->helpdesk_ticket_number,
                                            'sumber' => $request->sourceLabel(),
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('kode')
                                            <td data-col="kode" class="dt-col-primary">
                                                <a href="{{ route('od-report.requests.show', $request) }}" class="dt-primary-link">{{ $request->code }}</a>
                                            </td>
                                            @break
                                        @case('kategori')
                                            <td data-col="kategori">
                                                @if ($request->category)<span title="{{ $request->category->label() }}">{{ $request->category->code }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('tanggal')
                                            <td data-col="tanggal" class="dt-num">{{ $request->created_at->format('d/m/Y H:i') }}</td>
                                            @break
                                        @case('diperbarui')
                                            <td data-col="diperbarui" class="dt-num">{{ $request->updated_at->format('d/m/Y H:i') }}</td>
                                            @break
                                        @case('jadwal_observasi')
                                            <td data-col="jadwal_observasi" class="dt-num">{!! $request->jadwal_observasi ? e($request->jadwal_observasi->format('d/m/Y')) : $emptyCell !!}</td>
                                            @break
                                        @case('whatsapp')
                                            <td data-col="whatsapp" class="dt-num">
                                                @if (filled($request->whatsapp))
                                                    <a href="{{ $request->whatsappLink() }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> {{ $request->whatsapp }}</a>
                                                @else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('email')
                                            <td data-col="email">
                                                @if (filled($request->email))
                                                    <a href="mailto:{{ $request->email }}" class="dt-truncate" title="{{ $request->email }}">{{ $request->email }}</a>
                                                @else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('proses')
                                            <td data-col="proses">
                                                @if ($titles->isNotEmpty())
                                                    <div class="dt-cell-flex">
                                                        <span class="dt-truncate dt-truncate-wide" title="{{ $titles->implode("\n") }}">{{ $titles->first() }}</span>
                                                        @if ($titles->count() > 1)
                                                            <span class="dt-more" title="{{ $titles->slice(1)->implode("\n") }}">+{{ $titles->count() - 1 }}</span>
                                                        @endif
                                                    </div>
                                                @else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('jumlah')
                                            <td data-col="jumlah" class="dt-num">{{ $titles->count() }}</td>
                                            @break
                                        @case('prioritas')
                                            <td data-col="prioritas">
                                                @if ($priority)<span class="badge {{ App\Models\DocumentRequest::priorityBadgeClass($priority) }}">{{ $priority }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                            @break
                                        @case('status')
                                            <td data-col="status"><span class="badge {{ App\Models\DocumentRequest::stageBadgeClass($stage) }}">{{ $stage }}</span></td>
                                            @break
                                        @case('progres')
                                            <td data-col="progres">
                                                <div class="dt-progress" title="{{ $progress }}% selesai">
                                                    <div class="progress"><div class="progress-bar bg-success" style="width: {{ $progress }}%"></div></div>
                                                    <span>{{ $progress }}%</span>
                                                </div>
                                            </td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada permintaan yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                <a href="{{ route('od-report.requests.index') }}" class="btn btn-default btn-sm">Tampilkan semua permintaan</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-inbox" title="Belum ada permintaan" text="Pengajuan dari form Permintaan Dokumen muncul di sini." />
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-data-table.footer :items="$requests" noun="permintaan" :table="$table" />
        </x-data-table>
    </div>
</section>
@endsection
