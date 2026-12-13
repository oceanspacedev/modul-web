@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Posisi" subtitle="Posisi kerja karyawan (berbeda dari Jabatan dan Hak Akses) beserta jumlah pemegangnya." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    @can('Create:Position')
                        <button type="button" class="btn btn-primary" data-record-add="#positionPanel">
                            <i class="fas fa-plus"></i> Tambah Posisi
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
                'routeBase' => 'position', 'subject' => 'Position', 'noun' => 'posisi', 'emptyIcon' => 'fa-id-badge',
                'emptyText' => 'Tambahkan posisi pertama untuk dipakai pada data karyawan.', 'addLabel' => 'Tambah Posisi', 'panel' => '#positionPanel',
            ])
        </div>
    </section>

    {{-- Panel tambah/edit hanya untuk yang boleh menambah atau mengubah. --}}
    @canany(['Create:Position', 'Update:Position'])
    <x-record-panel id="positionPanel" noun="Posisi" :store-url="route('position.store')" :update-url="route('position.update', '__ID__')">
        <div class="form-group mb-0">
            <label for="name">Nama Posisi <span class="text-danger">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                value="{{ old('name') }}" placeholder="Contoh: Staff Admin" maxlength="255" required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </x-record-panel>
    @endcanany
@endsection
