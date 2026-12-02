@extends('layout.main_template')

@section('content')
<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Edit Pelatihan" :subtitle="$training->title" :breadcrumbs="['Pelatihan' => null, 'Jadwal Pelatihan' => route('training.index'), $training->title => route('training.show', $training), 'Edit' => null]">
            <x-slot:actions>
                <a href="/training/{{ $training->id }}" class="btn btn-default">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <x-flash />

        <form action="{{ route('training.update', $training) }}" method="POST" id="trainingEditForm">
            @csrf
            @method('PUT')
            <div class="row">
                <div class="col-lg-7">
                    {{-- INFORMASI PELATIHAN --}}
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Informasi Pelatihan</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="title">Judul <span class="text-danger">*</span></label>
                                <input type="text" id="title" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $training->title) }}" required>
                                <x-field-error name="title" />
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="status">Status <span class="text-danger">*</span></label>
                                    <select id="status" name="status" class="form-control @error('status') is-invalid @enderror" required>
                                        @foreach (App\Enums\TrainingStatus::cases() as $status)
                                            <option value="{{ $status->value }}" @selected(old('status', $training->status->value) === $status->value)>{{ $status->label() }}</option>
                                        @endforeach
                                    </select>
                                    <x-field-error name="status" />
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="trainer_id">Pemateri <span class="text-danger">*</span></label>
                                    <select id="trainer_id" name="trainer_id" class="form-control @error('trainer_id') is-invalid @enderror" required>
                                        @foreach($users as $u)
                                            <option value="{{ $u->id }}" {{ (old('trainer_id', $training->trainer_id) == $u->id) ? 'selected' : '' }}>
                                                {{ $u->nama_lengkap }} ({{ $divisiNames[$u->divisi_id] ?? 'Divisi Umum' }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-field-error name="trainer_id" />
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="training_date">Tanggal <span class="text-danger">*</span></label>
                                    <input type="date" id="training_date" name="training_date" class="form-control @error('training_date') is-invalid @enderror"
                                           value="{{ old('training_date', \Carbon\Carbon::parse($training->training_date)->format('Y-m-d')) }}" required>
                                    <x-field-error name="training_date" />
                                </div>
                                <div class="form-group col-md-3 col-6">
                                    <label for="start_time">Mulai <span class="text-danger">*</span></label>
                                    <input type="time" id="start_time" name="start_time" class="form-control @error('start_time') is-invalid @enderror"
                                           value="{{ old('start_time', substr($training->start_time, 0, 5)) }}" required>
                                    <x-field-error name="start_time" />
                                </div>
                                <div class="form-group col-md-3 col-6">
                                    <label for="end_time">Selesai <span class="text-danger">*</span></label>
                                    <input type="time" id="end_time" name="end_time" class="form-control @error('end_time') is-invalid @enderror"
                                           value="{{ old('end_time', substr($training->end_time, 0, 5)) }}" required>
                                    <x-field-error name="end_time" />
                                </div>
                            </div>

                            @include('training.partials.meeting-fields')

                            <div class="form-group mb-0">
                                <label for="description">Deskripsi</label>
                                <textarea id="description" name="description" class="form-control @error('description') is-invalid @enderror" rows="3">{{ old('description', $training->description) }}</textarea>
                                <x-field-error name="description" />
                            </div>
                        </div>
                    </div>

                    {{-- MATERI --}}
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Materi</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label for="documents">Dokumen Materi</label>
                                <select id="documents" name="documents[]" class="form-control select2 @error('documents') is-invalid @enderror" multiple="multiple" data-placeholder="Pilih dokumen (opsional)">
                                    @foreach($documents as $doc)
                                        <option value="{{ $doc->id }}" {{ in_array($doc->id, old('documents', $selectedDocuments ?? [])) ? 'selected' : '' }}>
                                            {{ $doc->name }} ({{ $doc->dokumentype->name ?? 'Dokumen' }})
                                        </option>
                                    @endforeach
                                </select>
                                <x-field-error name="documents[]" />
                            </div>
                        </div>
                    </div>

                    {{-- ATURAN KUIS --}}
                    <div id="aturan-kuis">
                        @include('learning_module.partials.quiz-rules-fields', ['trainingRules' => $training, 'card' => true])
                    </div>

                    {{-- FORM EVALUASI --}}
                    @include('training.partials.evaluation-field', ['training' => $training])
                </div>

                {{-- PESERTA --}}
                <div class="col-lg-5">
                    <div class="card" id="peserta">
                        <div class="card-header">
                            <h3 class="card-title">
                                Peserta <span class="text-danger">*</span> <span class="badge badge-secondary"><span id="selectedCountBadge">0</span> dipilih</span>
                            </h3>
                            <div class="card-tools d-flex flex-wrap gap-1">
                                <button type="button" id="btnSelectAll" class="btn btn-xs btn-default">Pilih semua</button>
                                <button type="button" id="btnDeselectAll" class="btn btn-xs btn-default">Kosongkan</button>
                            </div>
                        </div>

                        <div class="card-body">
                            <p class="text-muted small mb-3">Menghapus centang peserta ikut menghapus presensi &amp; nilainya.</p>
                            @include('training.partials.participant-picker', ['selected' => old('participants', $selectedParticipants), 'saved' => $selectedParticipants])
                        </div>
                    </div>

                    {{-- PRESENSI --}}
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Pengaturan</h3>
                        </div>
                        <div class="card-body">
                            <div class="custom-control custom-switch mb-3">
                                {{-- Tanpa ini saklar yang dimatikan tidak terkirim, jadi presensi tidak pernah tertutup dari form ini. --}}
                                <input type="hidden" name="is_attendance_active" value="0">
                                <input type="checkbox" class="custom-control-input" id="is_attendance_active" name="is_attendance_active" value="1" {{ old('is_attendance_active', $training->isAttendanceOpenOrScheduled()) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="is_attendance_active">
                                    Buka presensi
                                </label>
                            </div>
                            <div class="custom-control custom-switch">
                                <input type="hidden" name="require_attendance_proof" value="0">
                                <input type="checkbox" class="custom-control-input" id="require_attendance_proof" name="require_attendance_proof" value="1" {{ old('require_attendance_proof', $training->require_attendance_proof) ? 'checked' : '' }}>
                                <label class="custom-control-label" for="require_attendance_proof">
                                    Wajib upload bukti screenshot
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- SIMPAN --}}
                    <div class="card">
                        <div class="card-body">
                            <button type="submit" class="btn btn-primary btn-block">Simpan Perubahan</button>
                            <a href="/training/{{ $training->id }}" class="btn btn-default btn-block">Batal</a>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize select2 for documents
    if (typeof $ !== 'undefined' && $.fn.select2) {
        $('#documents').select2({
            width: '100%',
            placeholder: 'Pilih dokumen (opsional)'
        });
    }
});
</script>
@endsection
