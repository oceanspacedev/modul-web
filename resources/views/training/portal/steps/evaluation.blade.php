{{--
    Kartu langkah Form Evaluasi di portal peserta. Urutan dan nomor langkahnya diatur pemateri (Training::portalSteps()); variabel
    lain berasal dari training/portal/index.blade.php.
--}}
<!-- FORM EVALUASI PELATIHAN -->
@if($training->hasEvaluationForm())
<div class="content-card" id="evaluationCard">
    <div class="content-card-header flex-wrap">
        <span><span class="badge badge-primary mr-1">Langkah {{ $stepNumber['evaluation'] }}</span> Evaluasi Pelatihan</span>
        @if($evaluation)
            <span class="badge badge-success">Terisi</span>
        @else
            <span class="text-muted small">{{ $training->evaluationQuestions->count() }} Pertanyaan</span>
        @endif
    </div>

    @if($evaluation)
        <div class="alert alert-success mb-0">
            <i class="fas fa-check-circle mr-1"></i>
            <strong>Terima kasih, evaluasi Anda sudah tersimpan.</strong>
            <span class="small d-block mt-1">Dikirim pada {{ $evaluation->submitted_at->translatedFormat('j F Y, H:i') }} WIB.</span>
        </div>
    @elseif($closedMessage)
        <p class="text-muted small mb-0">Evaluasi tidak diisi.</p>
    @elseif($attendanceBarrier)
        <p class="text-muted small mb-0">{{ $attendanceBarrier }}</p>
    @elseif($training->isEvaluationOpen())
        {{-- Batas waktu form evaluasi dengan hitung mundur, seperti pretest, posttest, dan presensi. --}}
        @include('training.partials.portal-deadline', ['phase' => 'evaluation'])
        <p class="text-muted small mb-3">
            Beri penilaian singkat tentang pemateri dan pelatihan ini{{ $evaluationFollowsPosttest ? ' sebelum mengerjakan kuis' : '' }}.
            Nama, jabatan, dan data pelatihan sudah terisi otomatis.
        </p>
        <a href="{{ $evaluationUrl }}" class="btn btn-primary btn-block">
            Isi Form Evaluasi
        </a>
    @else
        <div class="text-center py-4 text-muted">
            @if($training->evaluationOpensAt())
                Form evaluasi dibuka otomatis {{ \App\Models\Training::timeLabel($training->evaluationOpensAt()) }} WIB.
            @elseif($training->evaluationTimedOut())
                Waktu pengisian form evaluasi sudah habis.
            @else
                Form evaluasi belum dibuka oleh pemateri.
            @endif
        </div>
    @endif
</div>
@endif
