{{--
    Baris Presensi di Kontrol Sesi Pelatihan (training/show.blade.php). Urutan barisnya mengikuti Urutan Langkah Peserta.
--}}
<!-- AKSES ABSENSI: dibuka, dijadwalkan, dan dibatasi waktunya seperti pretest dan posttest -->
@if($training->attendanceFromMeeting())
    {{-- Presensi dari catatan meeting: tidak ada form di portal untuk dibuka. Barisnya menunjukkan langkah berikutnya
         menurut keadaan: jalankan monitoring, periksa dan simpan presensi, atau lihat yang sudah direkap. --}}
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
    <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
        {{-- Teksnya panjang: boleh menyusut supaya tombolnya tetap di kanan seperti baris lain. --}}
        <div class="min-w-0" style="flex: 1 1 24rem">
            <div class="text-sm font-weight-bold">Presensi dari {{ $attendanceMeetingLabel }}</div>
            <div class="text-muted text-xs">Diambil dari catatan {{ $attendanceMeetingLabel }}: peserta tidak mengisi presensi di portal, Anda yang memeriksa dan menyimpannya di halaman meeting.</div>
            <div class="text-muted text-xs">Peserta yang tercatat bergabung akan dipilih hadir. <a href="{{ $attendanceMeetingPage }}#meeting-rules">Ubah cara presensi</a></div>
            @if(! $training->canTakeAttendanceFromMeeting())
                <div class="text-warning text-xs">Monitoring {{ $attendanceMeetingLabel }} nonaktif: kehadiran baru tidak terekam. <a href="{{ route('training.edit', $training) }}">Aktifkan monitoring</a></div>
            @endif
            @if($hasMeetingRecords || $training->canTakeAttendanceFromMeeting())
                <div class="{{ $attendanceNext['class'] }} text-xs">{{ $attendanceNext['text'] }}</div>
            @endif
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
            <form action="{{ route('training.toggle-attendance-use', $training) }}" method="POST" class="m-0"
                data-confirm="Pelatihan ini tidak memakai presensi? Kotak, kolom, dan langkah presensi disembunyikan; data yang sudah masuk tetap tersimpan.">
                @csrf
                <button type="submit" class="btn btn-default btn-xs text-nowrap">Tidak Dipakai</button>
            </form>
            <a href="{{ $attendanceNext['url'] }}" class="btn {{ $attendanceNext['button'] }} btn-xs text-nowrap">{{ $attendanceNext['label'] }}</a>
        </div>
    </div>
@elseif($training->has_attendance)
    @include('training.partials.phase-access', [
        'phase' => 'attendance', 'heading' => 'Akses Presensi', 'noun' => 'Presensi',
        'questionCount' => null, 'emptyText' => '', 'lockedText' => 'Presensi ditutup untuk peserta',
        'toggleUrl' => route('training.toggle-attendance', $training),
        'intro' => 'Buka presensi sebelum evaluasi dan posttest. Saat pelatihan selesai, peserta tanpa konfirmasi tercatat Tidak Hadir. Jika ada bukti, nilai, atau evaluasi, periksa presensinya.',
        'extraControl' => [
            'url' => route('training.toggle-attendance-use', $training), 'label' => 'Tidak Dipakai',
            'confirm' => 'Pelatihan ini tidak memakai presensi? Kotak, kolom, dan langkah presensi disembunyikan; data yang sudah masuk tetap tersimpan.',
        ],
    ])
    @if($training->canTakeAttendanceFromMeeting())
        {{-- Monitoring aktif: presensi bisa diambil dari kehadiran di meeting, tanpa form di portal. --}}
        <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="min-w-0">
                <div class="text-sm font-weight-bold">Cara Presensi</div>
                <div class="text-muted text-xs">Peserta mengisi presensi di portal. Monitoring {{ $training->meetingPlatformLabel() }} aktif, jadi presensi juga bisa diambil dari kehadiran di meeting tanpa diisi peserta.</div>
            </div>
            <a href="{{ route('training.meeting.show', $training) }}#meeting-rules" class="btn btn-default btn-xs text-nowrap flex-shrink-0">Ubah Cara Presensi</a>
        </div>
    @endif
@else
    <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="min-w-0">
            <div class="text-sm font-weight-bold">Akses Presensi</div>
            <div class="text-muted text-xs">Presensi tidak dipakai di pelatihan ini</div>
        </div>
        <form action="{{ route('training.toggle-attendance-use', $training) }}" method="POST" class="m-0 flex-shrink-0">
            @csrf
            <button type="submit" class="btn btn-default btn-xs text-nowrap">Pakai Presensi</button>
        </form>
    </div>
@endif

<!-- FORM PRESENSI: kolom yang disusun sendiri menggantikan syarat foto bukti lama. Tampilannya mengikuti baris Form Evaluasi. -->
@if($training->attendanceFromMeeting())
    {{-- Tanpa form presensi di portal, kolom dan foto buktinya tidak diisi siapa pun. --}}
@elseif($training->hasAttendanceForm())
<div class="list-group-item d-flex flex-wrap align-items-start justify-content-between gap-2">
    <div class="min-w-0">
        <div class="text-sm font-weight-bold">Form Presensi</div>
        <div class="text-muted text-xs">Diisi peserta saat menekan "Saya Hadir"</div>
        <a href="{{ route('training.attendance-form.index', $training) }}" class="text-xs">Kelola kolom ({{ $training->attendanceFields->count() }})</a>
    </div>
</div>
@elseif($training->has_attendance)
<div class="list-group-item d-flex flex-wrap align-items-start justify-content-between gap-2">
    <div class="min-w-0">
        <div class="text-sm font-weight-bold">Form Presensi</div>
        <div class="text-muted text-xs">
            {{ $training->require_attendance_proof ? ($training->isOnline() ? 'Wajib upload foto selfie/meeting' : 'Wajib upload foto kehadiran') : 'Presensi tanpa upload foto' }}
        </div>
        <a href="{{ route('training.attendance-form.index', $training) }}" class="text-xs">Kelola kolom (0)</a>
    </div>
    <form action="/training/{{ $training->id }}/toggle-proof" method="POST" class="m-0 flex-shrink-0">
        @csrf
        <button type="submit" class="btn btn-default btn-xs text-nowrap">
            {{ $training->require_attendance_proof ? 'Jadikan Opsional' : 'Wajibkan Foto' }}
        </button>
    </form>
</div>
@endif
