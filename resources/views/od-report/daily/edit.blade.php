@extends('layout.main_template')

@section('content')
<section class="content-header">
    <div class="container-fluid">
        @php($backUrl = request('back') === 'weekly' ? route('od-report.weekly') : route('od-report.daily.index'))
        <x-page-header title="Edit Aktivitas" :subtitle="$activity->user->nama_lengkap.' · '.$activity->date->format('d/m/Y')"
            :breadcrumbs="['Daily Report' => route('od-report.daily.index'), 'Edit' => null]">
            <x-slot:actions>
                <a href="{{ $backUrl }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <div class="row">
            <div class="col-lg-8">
                <form action="{{ route('od-report.daily.update', $activity) }}" method="POST" class="card">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="back" value="{{ request('back') }}">
                    <div class="card-body pb-0">
                        @include('od-report.daily._fields')
                    </div>
                    <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
                        <a href="{{ $backUrl }}" class="btn btn-default">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection
