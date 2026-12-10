{{--
    Baris Presensi di Kontrol Sesi Pelatihan (training/show.blade.php). Urutan barisnya mengikuti Urutan Langkah Peserta.
--}}
<!-- AKSES ABSENSI: dibuka, dijadwalkan, dan dibatasi waktunya seperti pretest dan posttest -->
@php
    // Form presensi (kolom isian atau foto bukti) diatur dari menu baris ini, bukan baris tersendiri.
    $attendanceFieldCount = $training->attendanceFields->count();
    $attendanceMenu = [
        ['header' => 'Form Presensi'],
        ['label' => 'Kelola kolom ('.$attendanceFieldCount.')', 'url' => route('training.attendance-form.index', $training)],
        ...($training->has_attendance && ! $training->hasAttendanceForm() ? [[
            'label' => $training->require_attendance_proof ? 'Jadikan Opsional' : 'Wajibkan Foto',
            'url' => url('/training/'.$training->id.'/toggle-proof'), 'post' => true,
        ]] : []),
    ];
    $attendanceNote = match (true) {
        $training->hasAttendanceForm() => 'Peserta mengisi form '.$attendanceFieldCount.' kolom saat menekan "Saya Hadir"',
        (bool) $training->require_attendance_proof => $training->isOnline() ? 'Wajib upload foto selfie/meeting' : 'Wajib upload foto kehadiran',
        default => null,
    };
@endphp
@if($training->has_attendance)
    @include('training.partials.phase-access', [
        'phase' => 'attendance', 'heading' => 'Akses Presensi', 'noun' => 'Presensi', 'icon' => 'fas fa-user-check',
        'questionCount' => null, 'emptyText' => '', 'lockedText' => 'Presensi ditutup untuk peserta',
        'toggleUrl' => route('training.toggle-attendance', $training),
        'intro' => 'Jam buka dan jam tutup berlaku sama untuk semua peserta. Setelah jam tutup lewat, presensi tertutup sendiri dan peserta yang belum mengisi tercatat Belum Absen.',
        'subtext' => $attendanceNote,
        'menu' => $attendanceMenu,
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
                <span class="badge badge-secondary" title="Presensi tidak dipakai di pelatihan ini">Tidak dipakai</span>
            </div>
        </div>
        <div class="training-step-actions">
            <form action="{{ route('training.toggle-attendance-use', $training) }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="btn btn-default btn-sm text-nowrap">Pakai Presensi</button>
            </form>
            @include('training.partials.step-menu', ['label' => 'Akses Presensi', 'menu' => []])
        </div>
    </div>
@endif
