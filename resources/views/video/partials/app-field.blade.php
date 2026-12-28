{{-- Aplikasi yang menampilkan video ini sebagai panduan. $video: null di form tambah; $applications: pilihannya. --}}
@php
    // Setelah validasi gagal, tanpa centang berarti memang dikosongkan, bukan kembali ke pilihan yang tersimpan.
    $selectedApplications = array_map('intval', (array) (session()->hasOldInput() ? old('application_ids') : $video?->applications->modelKeys()));
@endphp
@if ($applications->isNotEmpty())
<div class="form-group mt-3 mb-0" role="group" aria-labelledby="applications-label">
    <label id="applications-label" class="d-block">Tampilkan di aplikasi</label>
    <div class="row">
        @foreach ($applications as $application)
            <div class="col-6 col-md-4">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="application-{{ $application->code }}" name="application_ids[]" value="{{ $application->id }}" @checked(in_array($application->id, $selectedApplications, true))>
                    <label class="custom-control-label font-weight-normal" for="application-{{ $application->code }}">
                        {{ $application->name }}@unless ($application->is_active) <span class="text-muted">(nonaktif)</span>@endunless
                    </label>
                </div>
            </div>
        @endforeach
    </div>
    @if ($errors->has('application_ids') || $errors->has('application_ids.*'))
        <div class="invalid-feedback d-block">{{ $errors->first('application_ids') ?: $errors->first('application_ids.*') }}</div>
    @endif
    <small class="form-text text-muted">Boleh lebih dari satu. Aplikasi HP hanya memutar file yang diunggah, tanpa pretest atau posttest.</small>
</div>
@endif
