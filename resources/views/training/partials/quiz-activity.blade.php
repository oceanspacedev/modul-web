<div id="quizReturn" role="status" class="alert alert-info shadow" hidden
     style="position:fixed;bottom:1rem;left:50%;transform:translateX(-50%);width:min(92%,28rem);z-index:1050">
    <strong>Anda kembali ke halaman ujian</strong>
    <p id="quizReturnText" class="mb-2"></p>
    <button class="btn btn-primary btn-sm" type="button" onclick="this.parentElement.hidden = true">Lanjutkan pengerjaan</button>
</div>
<script>
window.prepareTrainingQuiz = function (form, onStart) {
    const consent = document.getElementById('quizConsent');
    const start = document.getElementById('quizStart');
    const notice = document.getElementById('quizReturn');
    const key = 'training-activity:' + form.action + ':' + form.elements.attempt_number.value;
    const field = document.createElement('input');
    field.type = 'hidden';
    field.name = 'quiz_activity';
    form.appendChild(field);
    let activity = null;
    let acceptedAt = null;
    let leftAt = null;
    let finished = false;
    let hideTimer;

    function save() {
        field.value = JSON.stringify(activity);
        try { sessionStorage.setItem(key, field.value); } catch {}
    }

    function recordUntil(now, returned) {
        if (leftAt === null) return;
        // Browser dapat menunda penghitung waktu saat aplikasi berada di latar belakang.
        const end = deadline.endsAt();
        if (end !== null && now >= end) {
            now = end;
            returned = false;
        }
        const from = leftAt;
        leftAt = null;
        const seconds = Math.floor((now - from) / 1000);
        if (seconds < 5) return;
        activity.periods.push({from, until: now, returned});
        save();
        if (!returned) return;
        const duration = [seconds >= 60 ? Math.floor(seconds / 60) + ' menit' : '',
            seconds % 60 ? seconds % 60 + ' detik' : ''].filter(Boolean).join(' ');
        document.getElementById('quizReturnText').textContent =
            'Halaman soal tidak terlihat selama ' + duration + '. Waktu ini sudah tercatat. Silakan lanjutkan.';
        notice.hidden = false;
        clearTimeout(hideTimer);
        hideTimer = setTimeout(() => { notice.hidden = true; }, 6000);
    }

    // Satu periode hanya saat halaman tersembunyi. Kehilangan fokus saja tidak cukup.
    document.addEventListener('visibilitychange', () => {
        if (!activity || finished) return;
        if (document.hidden) {
            clearTimeout(hideTimer);
            notice.hidden = true;
            leftAt ??= Date.now();
        } else {
            recordUntil(Date.now(), true);
        }
    });

    consent.checked = false;
    start.disabled = true;
    consent.addEventListener('change', () => {
        acceptedAt = consent.checked ? Date.now() : null;
        start.disabled = !consent.checked;
    });
    start.addEventListener('click', async () => {
        if (finished || activity || !consent.checked || acceptedAt === null || start.disabled) return;
        start.disabled = true;
        consent.disabled = true;
        const error = document.getElementById('quizStartError');
        error.hidden = true;
        try {
            if (!await deadline.canStart() || finished) {
                if (!finished) consent.disabled = start.disabled = false;
                return;
            }
        } catch {
            consent.disabled = start.disabled = false;
            error.textContent = 'Waktu ujian belum bisa diperiksa. Cek koneksi, lalu tekan Mulai lagi.';
            error.hidden = false;
            return;
        }
        activity = {acceptedAt, startedAt: Date.now(), periods: []};
        // Muat ulang dalam tab dan percobaan yang sama tetap membawa catatan sebelumnya.
        try {
            const saved = JSON.parse(sessionStorage.getItem(key));
            if (saved?.startedAt && Array.isArray(saved.periods)) activity = saved;
        } catch {}
        save();
        onStart();
        if (document.hidden) leftAt = Date.now();
    });

    function finish() {
        if (!activity || finished) return;
        finished = true;
        recordUntil(Date.now(), false);
        notice.hidden = true;
        deadline.stop();
        try { sessionStorage.removeItem(key); } catch {}
    }

    const deadline = window.startQuizDeadline(() => {
        if (!activity) {
            finished = true;
            window.location.replace(@json($phaseUrls['portal']));
            return;
        }
        if (finished) return;
        form.elements.is_time_up.value = '1';
        form.dispatchEvent(new Event('quiz-expired'));
    });

    return {finish};
};
</script>
