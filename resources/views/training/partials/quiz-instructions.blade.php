@php
    $label = $training->phaseLabel($phase);
    $limit = $training->maxAttempts($phase);
@endphp
<section class="text-left" aria-labelledby="quizInstructionsTitle">
    <h2 class="h5 mb-2" id="quizInstructionsTitle">Petunjuk Pengerjaan {{ $label }}</h2>
    <p class="text-muted mb-3">{{ $questions->count() }} soal · Percobaan ke-{{ $attemptNumber }}{{ $limit ? ' dari '.$limit : ' · Tanpa batas percobaan' }}</p>
    @if($closesAt)
        <p class="alert alert-warning">{{ $label }} ditutup otomatis pukul {{ $closesAt->format('H:i') }} WIB.
            Waktu tetap berjalan selama Anda membaca petunjuk. Setelah mulai, jawaban yang sudah diisi akan dikirim saat waktu habis.</p>
    @endif
    <ul class="pl-3 mb-3">
        <li class="mb-2">Pastikan koneksi stabil. Selesaikan keperluan lain sebelum mulai.</li>
        @if($training->isOnline())
            <li class="mb-2">Atur kamera dan mikrofon sesuai arahan pemateri. Jika memakai satu perangkat, biarkan {{ $training->meeting_platform === 'zoom' ? 'Zoom' : 'aplikasi rapat' }} tetap berjalan di latar belakang.</li>
        @endif
        <li class="mb-2">Kerjakan secara mandiri. Usahakan tetap di halaman soal sampai selesai.</li>
        <li>Setelah mulai, setiap kali halaman soal tidak terlihat selama 5 detik atau lebih, durasinya akan tercatat untuk pemateri. Berpindah aplikasi tidak mengirim jawaban.</li>
    </ul>
    <label class="d-flex align-items-start mb-3" for="quizConsent">
        <input type="checkbox" class="mt-1 mr-2" id="quizConsent" autocomplete="off">
        <span>Saya telah membaca dan memahami petunjuk pengerjaan.</span>
    </label>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-default" href="{{ $phaseUrls['portal'] }}">Kembali</a>
        <button type="button" class="btn btn-primary flex-grow-1" id="quizStart" disabled>Mulai {{ $label }}</button>
    </div>
    <p id="quizStartError" class="text-danger mt-2 mb-0" role="alert" hidden></p>
    <noscript>Aktifkan JavaScript untuk memulai ujian.</noscript>
</section>
