<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $phase === 'pretest' ? 'Pengerjaan Pretest' : 'Pengerjaan Kuis' }} - {{ $training->title }}</title>
    @include('layout.partials.portal-head')
</head>
<body class="prevent-select">

    <header class="quiz-header">
        <div class="container portal-container">
            <div class="d-flex justify-content-between align-items-center gap-2 quiz-header-inner">
                <div class="quiz-header-title min-w-0">
                    <h1 class="h6 mb-0 text-truncate">{{ $training->title }}</h1>
                    <span class="text-muted small">{{ $phase === 'pretest' ? 'Pretest Pelatihan' : 'Kuis Evaluasi Pelatihan' }}</span>
                </div>
                {{-- Tombol tema di luar grup badge yang membungkus, supaya tidak menambah baris header di ponsel. --}}
                <div class="d-flex align-items-center flex-nowrap gap-2 quiz-header-meta">
                    <div class="d-flex align-items-center flex-wrap justify-content-end gap-2">
                        <span class="badge badge-warning" id="deadlineBadge" title="Kuis ditutup otomatis saat waktu habis" hidden>
                            <i class="far fa-clock"></i> Sisa waktu <span id="deadlineClock"></span>
                        </span>
                        <span class="badge badge-primary">
                            {{ $questions->count() }} Soal
                        </span>
                    </div>
                    @include('layout.partials.theme-toggle', ['class' => 'portal-theme-toggle'])
                </div>
            </div>
        </div>
    </header>

    <main class="container portal-container mb-5">
        <div id="quizPreparation" class="question-card mx-auto" style="max-width: 38rem">
            @include('training.partials.quiz-instructions')
        </div>
        <form action="{{ $phaseUrls['quiz'] }}" method="POST" id="formQuiz" hidden>
            @csrf
            <input type="hidden" name="attempt_number" value="{{ $attemptNumber }}">
            <input type="hidden" name="is_time_up" id="isTimeUp" value="0">

            @foreach($questions as $index => $q)
            <div class="question-card">
                <div class="mb-3">
                    <span class="badge badge-secondary mr-2">Soal {{ $index + 1 }}</span>
                    @if($q->type === 'essay')
                        <span class="badge badge-primary mr-2">Essay / Uraian</span>
                    @endif
                    <strong class="d-block mt-2 text-break" style="font-size: 0.9375rem;">{{ $q->question }}</strong>
                    @if($q->imageUrl())
                        <img src="{{ $q->imageUrl() }}" alt="Gambar soal {{ $index + 1 }}" class="quiz-img mt-2">
                    @endif
                </div>

                @if($q->type === 'essay')
                    <div class="mt-3">
                        <label class="d-block mb-1">Jawaban Anda</label>
                        <textarea name="answers[{{ $q->id }}]" class="form-control" rows="4" placeholder="Ketikkan penjelasan atau jawaban Anda secara lengkap..." required></textarea>
                    </div>
                @else
                    <div class="mt-3">
                        @foreach($q->options() as $optKey => $optVal)
                            <label class="option-label" for="q_{{ $q->id }}_{{ $optKey }}">
                                <input type="radio" name="answers[{{ $q->id }}]" value="{{ $optKey }}" id="q_{{ $q->id }}_{{ $optKey }}" {{ $loop->first ? 'required' : '' }}>
                                <div class="min-w-0 text-break">
                                    <strong>{{ strtoupper($optKey) }}.</strong> {{ $optVal }}
                                    @if($q->optionImageUrl($optKey))
                                        <img src="{{ $q->optionImageUrl($optKey) }}" alt="Gambar pilihan {{ strtoupper($optKey) }}" class="quiz-img quiz-opt-img mt-1">
                                    @endif
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>
            @endforeach

            <div class="card p-4 text-center mb-5">
                <p class="text-muted small mb-3">Pastikan Anda telah memeriksa kembali seluruh jawaban.</p>
                <div class="d-flex justify-content-center flex-wrap gap-2">
                    <a href="/training/portal/{{ $participant->token }}" class="btn btn-default px-4">Batal</a>
                    <button type="submit" id="btnSubmitQuiz" class="btn btn-primary px-4" onclick="return confirm('Kirimkan seluruh jawaban kuis ini?')">
                        Kirim Jawaban
                    </button>
                </div>
            </div>
        </form>
    </main>

    @include('training.partials.quiz-deadline-script')
    @include('training.partials.quiz-safe-submit-script')
    @include('training.partials.quiz-activity')
    <script>
    (function() {
        const form = document.getElementById('formQuiz');
        const quiz = window.prepareTrainingQuiz(form, () => {
            document.getElementById('quizPreparation').hidden = true;
            form.hidden = false;
            window.scrollTo(0, 0);
        });
        form.addEventListener('submit', event => {
            if (form.hidden) event.preventDefault();
            if (!event.defaultPrevented) quiz.finish();
        });
        form.addEventListener('quiz-expired', () => {
            quiz.finish();
            window.sendQuizSafely(5000);
        });

        // Prevent Copy, Cut, Context Menu
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
            return false;
        });
        document.addEventListener('copy', function(e) {
            e.preventDefault();
            return false;
        });
        document.addEventListener('cut', function(e) {
            e.preventDefault();
            return false;
        });
    })();
    </script>
    @include('training.partials.portal-submit-guard')
</body>
</html>
