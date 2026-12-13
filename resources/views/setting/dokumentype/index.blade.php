@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Tipe Dokumen" subtitle="Kategori yang dipakai untuk mengelompokkan dokumen." eyebrow="Pengaturan / Master Data">
                <x-slot:actions>
                    @can('Create:DokumenType')
                        <button type="button" class="btn btn-primary" data-record-add="#dokumentypePanel">
                            <i class="fas fa-plus"></i> Tambah Tipe Dokumen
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
                'routeBase' => 'dokumentype', 'subject' => 'DokumenType', 'noun' => 'tipe dokumen', 'emptyIcon' => 'fa-folder',
                'emptyText' => 'Tambahkan tipe dokumen pertama untuk mengelompokkan dokumen.', 'addLabel' => 'Tambah Tipe Dokumen', 'panel' => '#dokumentypePanel',
            ])
        </div>
    </section>

    {{-- Panel tambah/edit hanya untuk yang boleh menambah atau mengubah. --}}
    @canany(['Create:DokumenType', 'Update:DokumenType'])
    <x-record-panel id="dokumentypePanel" noun="Tipe Dokumen" :store-url="route('dokumentype.store')" :update-url="route('dokumentype.update', '__ID__')">
        <div class="form-group mb-0">
            <label for="name">Nama Tipe Dokumen <span class="text-danger">*</span></label>
            <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" name="name"
                value="{{ old('name') }}" placeholder="Contoh: SOP" maxlength="255" required>
            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </x-record-panel>
    @endcanany
@endsection
