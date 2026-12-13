@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Edit Peran" :subtitle="$role->name.($role->description() ? ': '.$role->description() : '')" eyebrow="Pengaturan / Peran & Hak Akses">
                <x-slot:actions>
                    <a href="{{ route('roles.show', $role) }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            <form action="{{ route('roles.update', $role) }}" method="POST">
                @csrf
                @method('PUT')
                @include('setting.role._form')
                <div class="d-flex justify-content-end flex-wrap gap-2 mb-0">
                    <a href="{{ route('roles.show', $role) }}" class="btn btn-default">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </section>
@endsection
