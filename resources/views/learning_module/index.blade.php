@extends('layout.main_template')

{{-- Kelola Modul: satu kolom satu data, dan kolom yang tampil dipilih sendiri oleh pengguna (App\Support\LearningModuleTable). --}}
@php
    $columns = $table->columns();
    $emptyCell = '<span class="dt-empty" aria-label="Kosong">–</span>';
@endphp

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Kelola Modul" subtitle="Pretest → materi video/dokumen → posttest." eyebrow="Modul Belajar / Kelola Modul">
            <x-slot:actions>
                <a href="{{ route('learning-module.create') }}" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Tambah Modul
                </a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        @include('learning_module.partials.alerts')

        <x-data-table :name="App\Support\LearningModuleTable::KEY" :columns="$columns" class="card">
            <div class="card-header filter-toolbar data-table-toolbar">
                <form action="{{ route('learning-module.index') }}" method="GET" class="data-table-search m-0" role="search">
                    @foreach ($table->searchParams() as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <x-search-field placeholder="Cari modul..."
                        :clear-url="route('learning-module.index', request()->except(['search', 'page']))" />
                </form>
                <div class="data-table-actions">
                    <x-data-table.filter-menu :filters="$table->filters()" />
                    <x-data-table.sort-menu :columns="$columns" :direction="$table->direction()" />
                    <x-data-table.column-menu :columns="$columns" />
                </div>
            </div>
            <x-data-table.chips :chips="$table->chips()" :reset-url="$table->resetUrl()" />

            <div @class(['card-body table-responsive p-0', 'table-empty-wrap' => $modules->isEmpty()])>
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
                        @forelse ($modules as $module)
                            <tr>
                                @foreach ($columns as $column)
                                    @php
                                        $key = $column['key'];
                                        // Kolom teks biasa: isinya satu baris, terpotong bila panjang (lengkapnya di tooltip).
                                        $text = match ($key) {
                                            'deskripsi' => $module->description,
                                            'divisi' => $module->divisis->isEmpty() ? 'Semua divisi' : $module->divisis->pluck('name')->join(', '),
                                            'jabatan' => $module->jabatans->isEmpty() ? 'Semua jabatan' : $module->jabatans->pluck('name')->join(', '),
                                            'mode' => App\Support\LearningModuleTable::MODE_LABELS[$module->quiz_mode] ?? $module->quiz_mode,
                                            default => null,
                                        };
                                        $number = match ($key) {
                                            'materi' => $module->items_count,
                                            'soal' => $module->questions_count,
                                            'kkm' => $module->passing_score,
                                            'peserta' => $module->participants_count,
                                            default => null,
                                        };
                                        $date = match ($key) {
                                            'dibuat' => $module->created_at,
                                            'diperbarui' => $module->updated_at,
                                            default => null,
                                        };
                                    @endphp
                                    @switch($key)
                                        @case('judul')
                                            <td data-col="judul" class="dt-col-primary">
                                                <a href="{{ route('learning-module.show', $module) }}" class="dt-primary-link dt-truncate dt-truncate-wide" title="{{ $module->title }}">{{ $module->title }}</a>
                                            </td>
                                            @break
                                        @case('materi')
                                        @case('soal')
                                        @case('kkm')
                                        @case('peserta')
                                            <td data-col="{{ $key }}" class="dt-num">{{ $number }}</td>
                                            @break
                                        @case('status')
                                            <td data-col="status">
                                                @if ($module->is_published)
                                                    <span class="badge badge-success">Dipublikasikan</span>
                                                @else
                                                    @php
                                                        $missing = array_filter([$module->items_count ? null : 'materi', $module->questions_count ? null : 'soal']);
                                                    @endphp
                                                    <span class="badge badge-secondary" @if ($missing) title="Belum ada {{ implode(' & ', $missing) }}" @endif>Draft</span>
                                                @endif
                                            </td>
                                            @break
                                        @case('dibuat')
                                        @case('diperbarui')
                                            <td data-col="{{ $key }}" class="dt-num">{!! $date ? e($date->format('d/m/Y H:i')) : $emptyCell !!}</td>
                                            @break
                                        @default
                                            <td data-col="{{ $key }}">
                                                @if (filled($text))<span class="dt-truncate" title="{{ $text }}">{{ $text }}</span>@else{!! $emptyCell !!}@endif
                                            </td>
                                    @endswitch
                                @endforeach
                                <td class="text-right text-nowrap col-sticky-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if($module->is_published)
                                            <a href="{{ route('learning-module.show', $module) }}" class="btn btn-default btn-xs">Rekap</a>
                                        @else
                                            <a href="{{ route('learning-module.show', $module) }}" class="btn btn-primary btn-xs">Lanjutkan</a>
                                        @endif
                                        <div class="dropdown">
                                            <button class="btn btn-default btn-xs dropdown-toggle" type="button" data-toggle="dropdown" data-boundary="window" aria-haspopup="true" aria-expanded="false">
                                                Aksi
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                <a class="dropdown-item" href="{{ route('learning-module.edit', $module) }}">Edit Modul & Materi</a>
                                                <a class="dropdown-item" href="{{ route('learning-module.questions.index', $module) }}">Kelola Soal</a>
                                                <form action="{{ route('learning-module.publish', $module) }}" method="POST" class="m-0"
                                                    @if($module->is_published) data-confirm="Tarik publikasi? Modul tidak lagi tampil untuk peserta." @endif>
                                                    @csrf
                                                    <button type="submit" class="dropdown-item">
                                                        {{ $module->is_published ? 'Tarik Publikasi' : 'Publikasikan' }}
                                                    </button>
                                                </form>
                                                <form action="{{ route('learning-module.export', $module) }}" method="POST" class="m-0">
                                                    @csrf
                                                    <button type="submit" class="dropdown-item">Export Rekap Excel</button>
                                                </form>
                                                <div class="dropdown-divider"></div>
                                                <form action="{{ route('learning-module.destroy', $module) }}" method="POST" class="m-0" data-confirm="Hapus modul ini beserta riwayat nilainya dari daftar?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger">Hapus Modul</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 1 }}" class="text-wrap table-empty-cell">
                                    <div class="table-empty-sticky">
                                        @if ($table->isNarrowed())
                                            <x-empty-state icon="fa-search" title="Tidak ada modul yang cocok" text="Ubah kata pencarian atau lepas filternya.">
                                                <a href="{{ route('learning-module.index') }}" class="btn btn-default btn-sm">Tampilkan semua modul</a>
                                            </x-empty-state>
                                        @else
                                            <x-empty-state icon="fa-layer-group" title="Belum ada modul belajar" text="Susun pretest, materi video/dokumen, dan posttest dalam satu modul.">
                                                <a href="{{ route('learning-module.create') }}" class="btn btn-primary btn-sm">Tambah Modul Pertama</a>
                                            </x-empty-state>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-data-table.footer :items="$modules" noun="modul" :table="$table" />
        </x-data-table>
    </div>
</section>
@endsection
