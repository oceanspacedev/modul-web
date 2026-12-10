@extends('layout.main_template')

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Edit Dokumen" :subtitle="$document->title"
            :breadcrumbs="['Approval Dokumen' => route('od-report.documents.index'), 'Edit' => null]">
            <x-slot:actions>
                <a href="{{ route('od-report.documents.index') }}" class="btn btn-default"><i class="fas fa-arrow-left"></i> Kembali</a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <div class="row">
            <div class="col-lg-7">
                <form action="{{ route('od-report.documents.update', $document) }}" method="POST" class="card" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="card-body">
                        @include('od-report.documents._fields')
                    </div>
                    <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
                        <a href="{{ route('od-report.documents.index') }}" class="btn btn-default">Batal</a>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>

            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Aktivitas terkait ({{ $document->activities->count() }})</h3></div>
                    <div class="card-body p-0">
                        @forelse ($document->activities as $activity)
                            <div class="px-3 py-2 border-bottom small">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <strong class="min-w-0 text-break">{{ $activity->name }}</strong>
                                    <span class="badge {{ $activity->badgeClass() }} flex-shrink-0">{{ $activity->result }}</span>
                                </div>
                                <span class="text-muted">{{ $activity->date->format('d/m/Y') }} &middot; {{ $activity->user->nama_lengkap }}</span>
                            </div>
                        @empty
                            <x-empty-state icon="fa-tasks" title="Belum ada aktivitas" text="Hubungkan aktivitas dari Daily Report." />
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
