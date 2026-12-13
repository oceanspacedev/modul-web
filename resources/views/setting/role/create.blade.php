@extends('layout.main_template')

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <x-page-header title="Tambah Peran" subtitle="Buat peran akses baru dan pilih hak aksesnya. Peran lalu diberikan ke pengguna dari form pengguna atau halaman peran ini." eyebrow="Pengaturan / Peran & Hak Akses">
                <x-slot:actions>
                    <a href="{{ route('roles.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
                </x-slot:actions>
            </x-page-header>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <x-flash />

            @if ($source)
                <div class="alert alert-light">Hak akses di bawah disalin dari peran <strong>{{ $source->name }}</strong>. Sesuaikan lalu simpan sebagai peran baru.</div>
            @endif

            <form action="{{ route('roles.store') }}" method="POST">
                @csrf
                @include('setting.role._form')
                <div class="d-flex justify-content-end flex-wrap gap-2 mb-0">
                    <a href="{{ route('roles.index') }}" class="btn btn-default">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </section>
@endsection
