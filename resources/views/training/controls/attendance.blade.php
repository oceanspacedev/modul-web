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
    $attendanceOffConfirm = 'Pelatihan ini tidak memakai presensi? Kotak, kolom, dan langkah presensi disembunyikan; data yang sudah masuk tetap tersimpan.';
@endphp
@if($training->attendanceFromMeeting())
    {{-- Presensi dari catatan meeting: tidak ada form di portal untuk dibuka. Barisnya menunjukkan langkah berikutnya
         menurut keadaan: jalankan monitoring, periksa dan simpan presensi, atau lihat yang sudah direkap. Tanpa form
         presensi di portal, kolom dan foto buktinya tidak diisi siapa pun, jadi menunya hanya memuat Tidak Dipakai. --}}
    @php
        $attendanceMeetingLabel = $training->meetingPlatformLabel() ?? 'meeting';
        $attendanceMeetingPage = route('training.meeting.show', $training);
        $attendanceUnsaved = $stats['pending'];
        $attendanceNext = match (true) {
            // Rapatnya belum terekam: yang perlu dilakukan pelatih adalah merekamnya saat sesi.
            ! $hasMeetingRecords => $training->hasLiveMeetingMonitoring()
                ? ['text' => "Belum ada catatan kehadiran. Saat sesi dimulai, buka halaman meeting dan klik Mulai Monitoring sebelum peserta masuk.", 'class' => 'text-muted', 'url' => $attendanceMeetingPage, 'label' => 'Buka Monitoring', 'button' => 'btn-primary']
                : ['text' => "Belum ada catatan kehadiran. Setelah rapat selesai, tarik kehadirannya di halaman meeting.", 'class' => 'text-muted', 'url' => $attendanceMeetingPage, 'label' => 'Buka Halaman Meeting', 'button' => 'btn-primary'],
            $attendanceUnsaved > 0 => ['text' => "{$attendanceUnsaved} peserta belum direkap. Setelah sesi selesai, periksa pasangan namanya lalu simpan.", 'class' => 'text-warning', 'url' => $attendanceMeetingPage.'#meeting-attendance', 'label' => 'Periksa & Simpan Presensi', 'button' => 'btn-primary'],
            default => ['text' => "Presensi sudah direkap: {$stats['attended']} hadir, {$stats['absent']} tidak hadir. Bisa diperiksa dan disimpan ulang kapan saja.", 'class' => 'text-success', 'url' => $attendanceMeetingPage.'#meeting-attendance', 'label' => 'Lihat Presensi', 'button' => 'btn-default'],
        };
    @endphp
    <div class="list-group-item training-step">
        <span class="training-step-icon" aria-hidden="true"><i class="fas fa-user-check"></i></span>
        <div class="training-step-body">
            <div class="training-step-title">
                <span>Presensi dari {{ $attendanceMeetingLabel }}</span>
            </div>
            <div class="text-muted text-xs">Diambil dari catatan {{ $attendanceMeetingLabel }}: peserta tidak mengisi presensi di portal, Anda yang memeriksa dan menyimpannya di halaman meeting.</div>
            <div class="text-muted text-xs">Peserta yang tercatat bergabung akan dipilih hadir. <a href="{{ $attendanceMeetingPage }}#meeting-rules">Ubah cara presensi</a></div>
            @if(! $training->canTakeAttendanceFromMeeting())
                <div class="text-warning text-xs">Monitoring {{ $attendanceMeetingLabel }} nonaktif: kehadiran baru tidak terekam. <a href="{{ route('training.edit', $training) }}">Aktifkan monitoring</a></div>
            @endif
            @if($hasMeetingRecords || $training->canTakeAttendanceFromMeeting())
                <div class="{{ $attendanceNext['class'] }} text-xs">{{ $attendanceNext['text'] }}</div>
            @endif
        </div>
        <div class="training-step-actions">
            <a href="{{ $attendanceNext['url'] }}" class="btn {{ $attendanceNext['button'] }} btn-sm text-nowrap">{{ $attendanceNext['label'] }}</a>
            @include('training.partials.step-menu', ['label' => 'Presensi dari '.$attendanceMeetingLabel, 'menu' => [
                ['label' => 'Tidak Dipakai', 'url' => route('training.toggle-attendance-use', $training), 'post' => true, 'confirm' => $attendanceOffConfirm],
            ]])
        </div>
    </div>
@elseif($training->has_attendance)
    @include('training.partials.phase-access', [
        'phase' => 'attendance', 'heading' => 'Akses Presensi', 'noun' => 'Presensi', 'icon' => 'fas fa-user-check',
        'questionCount' => null, 'emptyText' => '', 'lockedText' => 'Presensi ditutup untuk peserta',
        'toggleUrl' => route('training.toggle-attendance', $training),
        'intro' => 'Buka presensi sebelum evaluasi dan posttest. Saat pelatihan selesai, peserta tanpa konfirmasi tercatat Tidak Hadir. Jika ada bukti, nilai, atau evaluasi, periksa presensinya.',
        'subtext' => $attendanceNote,
        'menu' => $attendanceMenu,
        'extraControl' => ['url' => route('training.toggle-attendance-use', $training), 'label' => 'Tidak Dipakai', 'confirm' => $attendanceOffConfirm],
    ])
    @if($training->canTakeAttendanceFromMeeting())
        {{-- Monitoring aktif: presensi bisa diambil dari kehadiran di meeting, tanpa form di portal. --}}
        <div class="list-group-item training-step">
            <span class="training-step-icon" aria-hidden="true"><i class="fas fa-video"></i></span>
            <div class="training-step-body">
                <div class="training-step-title">
                    <span>Cara Presensi</span>
                </div>
                <div class="text-muted text-xs">Peserta mengisi presensi di portal. Monitoring {{ $training->meetingPlatformLabel() }} aktif, jadi presensi juga bisa diambil dari kehadiran di meeting tanpa diisi peserta.</div>
            </div>
            <div class="training-step-actions">
                <a href="{{ route('training.meeting.show', $training) }}#meeting-rules" class="btn btn-default btn-sm text-nowrap">Ubah Cara Presensi</a>
            </div>
        </div>
    @endif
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
