@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Area" subtitle="Badan usaha yang terdaftar beserta jumlah karyawannya." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    @can('Create:Area')
                        <button type="button" class="btn btn-primary" data-record-add="#areaPanel">
                            <i class="fas fa-plus"></i> Tambah Area
                        </button>
                    @endcan
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash :with-errors="false" />

            @include('setting.partials.master-table', [
                'routeBase' => 'area', 'subject' => 'Area', 'noun' => 'area', 'emptyIcon' => 'fa-building',
                'emptyText' => 'Tambahkan badan usaha pertama untuk mulai mengelompokkan karyawan.', 'addLabel' => 'Tambah Area', 'panel' => '#areaPanel',
            ])
        </div>
    </section>

    {{-- Panel tambah/edit hanya untuk yang boleh menambah atau mengubah. --}}
    @canany(['Create:Area', 'Update:Area'])
    <x-record-panel id="areaPanel" noun="Area" :store-url="route('area.store')" :update-url="route('area.update', '__ID__')">
        <div class="form-group mb-0">
            <label for="name">Nama Area <span class="text-danger">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                value="{{ old('name') }}" placeholder="Contoh: PT Maju Bersama" maxlength="255" required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </x-record-panel>
    @endcanany
@endsection
