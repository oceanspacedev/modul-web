{{--
    Baris Presensi di Kontrol Sesi Pelatihan (training/show.blade.php). Urutan barisnya mengikuti Urutan Langkah Peserta.
--}}
<!-- AKSES ABSENSI: dibuka, dijadwalkan, dan dibatasi waktunya seperti pretest dan posttest -->
@if($training->has_attendance)
    @include('training.partials.phase-access', [
        'phase' => 'attendance', 'heading' => 'Akses Presensi', 'noun' => 'Presensi', 'icon' => 'fas fa-user-check',
        'questionCount' => null, 'emptyText' => '', 'lockedText' => 'Presensi ditutup untuk peserta',
        'toggleUrl' => route('training.toggle-attendance', $training),
        'intro' => 'Jam buka dan jam tutup berlaku sama untuk semua peserta. Setelah jam tutup lewat, presensi tertutup sendiri dan peserta yang belum mengisi tercatat Belum Absen.',
        'extraControl' => [
            'url' => route('training.toggle-attendance-use', $training), 'label' => 'Tidak Dipakai',
            'confirm' => 'Pelatihan ini tidak memakai presensi? Kotak, kolom, dan langkah presensi disembunyikan; data yang sudah masuk tetap tersimpan.',
        ],
    ])
@else
    <div class="list-group-item training-step">
        <span class="training-step-icon" aria-hidden="true"><i class="fas fa-user-check"></i></span>
        <div class="training-step-body">
            <div class="training-step-title">
                <span>Akses Presensi</span>
                <span class="badge badge-secondary">Tidak dipakai</span>
            </div>
            <div class="text-muted text-xs">Presensi tidak dipakai di pelatihan ini</div>
        </div>
        <form action="{{ route('training.toggle-attendance-use', $training) }}" method="POST" class="m-0 training-step-actions">
            @csrf
            <button type="submit" class="btn btn-default btn-sm text-nowrap">Pakai Presensi</button>
        </form>
    </div>
@endif

<!-- FORM PRESENSI: kolom yang disusun sendiri menggantikan syarat foto bukti lama. Tampilannya mengikuti baris Form Evaluasi. -->
@if($training->hasAttendanceForm())
<div class="list-group-item training-step">
    <span class="training-step-icon" aria-hidden="true"><i class="fas fa-list-alt"></i></span>
    <div class="training-step-body">
        <div class="training-step-title">
            <span>Form Presensi</span>
            <span class="badge badge-info">{{ $training->attendanceFields->count() }} kolom</span>
        </div>
        <div class="text-muted text-xs">Diisi peserta saat menekan "Saya Hadir"</div>
        <a href="{{ route('training.attendance-form.index', $training) }}" class="text-xs">Kelola kolom ({{ $training->attendanceFields->count() }})</a>
    </div>
</div>
@elseif($training->has_attendance)
<div class="list-group-item training-step">
    <span class="training-step-icon" aria-hidden="true"><i class="fas fa-camera"></i></span>
    <div class="training-step-body">
        <div class="training-step-title">
            <span>Form Presensi</span>
            <span class="badge {{ $training->require_attendance_proof ? 'badge-info' : 'badge-secondary' }}">{{ $training->require_attendance_proof ? 'Foto wajib' : 'Tanpa foto' }}</span>
        </div>
        <div class="text-muted text-xs">
            {{ $training->require_attendance_proof ? ($training->isOnline() ? 'Wajib upload foto selfie/meeting' : 'Wajib upload foto kehadiran') : 'Presensi tanpa upload foto' }}
        </div>
        <a href="{{ route('training.attendance-form.index', $training) }}" class="text-xs">Kelola kolom (0)</a>
    </div>
    <form action="/training/{{ $training->id }}/toggle-proof" method="POST" class="m-0 training-step-actions">
        @csrf
        <button type="submit" class="btn btn-default btn-sm text-nowrap">
            {{ $training->require_attendance_proof ? 'Jadikan Opsional' : 'Wajibkan Foto' }}
        </button>
    </form>
</div>
@endif
