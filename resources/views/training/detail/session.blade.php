<section class="training-panel" id="kontrol-sesi" aria-labelledby="training-session-title" data-training-panel @if($activeSection !== 'kontrol-sesi') hidden @endif>
    <header class="training-panel-header">
        <h2 class="training-section-title" id="training-session-title">Kontrol Sesi</h2>
        <form action="{{ route('training.status', $training) }}" method="POST" id="formStatusPelatihan" class="training-status-form">
            @csrf
            <label for="training-session-status" class="text-sm mb-0">Status pelatihan</label>
            <select name="status" id="training-session-status" data-native-select class="form-control form-control-sm w-auto">
                @foreach(App\Enums\TrainingStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected($training->status === $status)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-default btn-sm">Simpan status</button>
            @if($training->isClosed())
                <small class="text-muted">Ubah status menjadi Berlangsung untuk membuka kembali langkah peserta.</small>
            @endif
        </form>
    </header>

    @if($training->status !== App\Enums\TrainingStatus::Completed)
        <dialog id="finish-training" class="border-0 rounded shadow p-4" style="max-width:min(30rem,94vw)" aria-labelledby="finish-heading">
            <h3 id="finish-heading" class="h5">Selesaikan pelatihan?</h3>
            <p>Semua langkah akan ditutup, termasuk yang dijadwalkan. Pastikan peserta sudah mengirim jawaban.</p>
            <p data-preview role="status"></p>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-default" data-cancel>Kembali</button>
                <a class="btn btn-outline-primary" href="{{ route('training.show', $training) }}#peserta" data-check>Periksa Peserta</a>
                <button type="button" class="btn btn-primary" data-finish disabled>Selesaikan Pelatihan</button>
            </div>
        </dialog>
        <script>
            (() => {
                const form = document.getElementById('formStatusPelatihan');
                const dialog = document.getElementById('finish-training');
                const finish = dialog.querySelector('[data-finish]');
                const preview = dialog.querySelector('[data-preview]');
                dialog.querySelector('[data-cancel]').onclick = () => dialog.close();
                dialog.querySelector('[data-check]').onclick = () => dialog.close();
                finish.onclick = () => form.submit();
                form.addEventListener('submit', async event => {
                    if (form.elements.status.value !== 'completed') return;
                    event.preventDefault();
                    finish.disabled = true;
                    preview.textContent = 'Menghitung peserta…';
                    dialog.showModal();
                    try {
                        const response = await fetch(@js(route('training.live-stats', [$training, 'preview' => 1])), {headers: {Accept: 'application/json'}});
                        if (!response.ok) throw new Error();
                        const data = await response.json();
                        preview.textContent = data.total + ' peserta';
                        @if($training->has_attendance)
                            preview.textContent += ' · ' + data.attended + ' hadir · ' + data.absent + ' tidak hadir';
                            @if($training->attendanceFromMeeting())
                                if (data.pending) preview.textContent += ' · ' + data.pending + ' belum direkap. Cocokkan nama dan simpan presensi meeting.';
                            @else
                                preview.textContent += ' · ' + data.review + ' perlu dicek. Peserta tanpa konfirmasi atau aktivitas akan tercatat Tidak Hadir.';
                            @endif
                        @endif
                        finish.disabled = false;
                    } catch {
                        preview.textContent = 'Jumlah peserta gagal dimuat. Kembali dan coba lagi.';
                    }
                });
            })();
        </script>
    @endif

    <div class="list-group list-group-flush border-top training-steps">
        @php $pretestQuestionCount = $training->questionsFor('pretest')->count(); @endphp
        @foreach($training->portalStepOrder() as $controlStep)
            @includeIf('training.controls.'.$controlStep)
        @endforeach
    </div>

    <details class="border-top training-rules">
        <summary class="text-sm"><i class="fas fa-sliders-h" aria-hidden="true"></i> Urutan peserta dan aturan kuis</summary>
        <div class="list-group list-group-flush">
            <div class="list-group-item training-step">
                <span class="training-step-icon" aria-hidden="true"><i class="fas fa-list-ol"></i></span>
                <div class="training-step-body">
                    <div class="training-step-title"><span>Urutan Langkah Peserta</span></div>
                    <div class="text-muted text-xs">
                        {{ implode(' → ', array_map(fn (string $step) => \App\Models\Training::PORTAL_STEPS[$step], $training->portalSteps())) }}
                    </div>
                </div>
                <button type="button" class="btn btn-default btn-sm text-nowrap" aria-label="Ubah urutan langkah peserta" data-toggle="modal" data-target="#portalStepsModal">Ubah</button>
            </div>

            <div class="list-group-item training-step">
                <span class="training-step-icon" aria-hidden="true"><i class="fas fa-clipboard-check"></i></span>
                <div class="training-step-body">
                    <div class="training-step-title"><span>Aturan Kuis</span></div>
                    @forelse(array_filter(\App\Models\Training::PHASES, fn ($phase) => $training->hasPhase($phase)) as $phase)
                        <div class="text-muted text-xs">
                            {{ \App\Models\Training::phaseLabel($phase) }}: {{ mb_strtolower(\App\Support\QuizRules::attemptsLabel($training->maxAttempts($phase))) }}
                            &middot; hasil {{ mb_strtolower(\App\Support\QuizRules::answersLabel($training->showsAnswers($phase))) }}
                            &middot; {{ $training->durationMinutes($phase) ? 'terbuka '.$training->durationMinutes($phase).' menit' : 'tanpa batas waktu' }}
                            &middot; mode {{ $training->quizMode($phase) === 'game' ? 'game' : 'formal' }}
                        </div>
                    @empty
                        <div class="text-muted text-xs">Tanpa kuis</div>
                    @endforelse
                    @if($training->has_posttest && $training->allowsQuizRetake() && $training->show_quiz_answers)
                        <div class="text-warning text-xs">Kunci jawaban terlihat, peserta bisa menyontek saat mengulang</div>
                    @endif
                </div>
                <button type="button" class="btn btn-default btn-sm text-nowrap" aria-label="Ubah aturan kuis" data-toggle="modal" data-target="#quizRulesModal">Ubah</button>
            </div>
        </div>
    </details>
</section>
