import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../resources/views/training/partials/quiz-activity.blade.php', import.meta.url), 'utf8')
    .split('<script>')[1].split('</script>')[0].replace("@json($phaseUrls['portal'])", "'/portal'");

function setup() {
    let now = 1800000000000;
    const document = new EventTarget();
    const fields = {};
    document.createElement = () => ({});
    document.getElementById = id => fields[id] ??= new EventTarget();
    const form = new EventTarget();
    form.elements = {attempt_number: {value: '1'}, is_time_up: {value: '0'}};
    form.appendChild = input => form.elements[input.name] = input;
    const state = {started: 0, submits: 0};
    const window = {
        location: {replace: url => state.redirect = url},
        startQuizDeadline(callback) {
            state.expire = callback;
            return {canStart: async () => true, endsAt: () => state.end ?? null, stop() {}};
        },
    };
    runInNewContext(script, {window, document, Event, Date: {now: () => now}, setTimeout: () => {}, clearTimeout});
    const quiz = window.prepareTrainingQuiz(form, () => state.started++);
    form.addEventListener('quiz-expired', () => { quiz.finish(); state.submits++; });
    function visible(value) {
        document.hidden = !value;
        document.dispatchEvent(new Event('visibilitychange'));
    }
    return {
        fields, state, form, quiz,
        visible, wait: ms => now += ms,
        periods: () => JSON.parse(form.elements.quiz_activity.value).periods,
        async begin() {
            fields.quizConsent.checked = true;
            fields.quizConsent.dispatchEvent(new Event('change'));
            fields.quizStart.dispatchEvent(new Event('click'));
            await new Promise(resolve => setImmediate(resolve));
        },
    };
}

test('tanpa persetujuan tidak mulai, waktu habis di petunjuk tidak mengirim', () => {
    const q = setup();
    assert.equal(q.fields.quizStart.disabled, true);
    q.fields.quizStart.dispatchEvent(new Event('click'));
    q.state.expire();
    assert.equal(q.state.redirect, '/portal');
    assert.equal(q.state.started, 0);
    assert.equal(q.state.submits, 0);
});

test('abaikan petunjuk dan jeda singkat, hitung sekali per periode, tidak kirim saat pindah aplikasi', async () => {
    const q = setup();
    q.visible(false); q.wait(9000); q.visible(true);
    await q.begin();
    assert.equal(q.state.started, 1);
    for (const ms of [4999, 5000, 10000, 30000, 60000]) {
        q.visible(false); q.wait(2000); q.visible(false); q.wait(ms - 2000); q.visible(true);
    }
    assert.deepEqual(q.periods().map(p => p.until - p.from), [5000, 10000, 30000, 60000]);
    assert.equal(q.state.submits, 0);
    assert.equal(q.fields.quizReturn.hidden, false);
    q.visible(false); q.wait(1000); q.visible(true);
    assert.equal(q.fields.quizReturn.hidden, true);
    assert.equal(q.periods().length, 4);
    q.visible(false); q.wait(8000); q.state.expire(); q.visible(true);
    assert.equal(q.form.elements.is_time_up.value, '1');
    assert.equal(q.periods().at(-1).returned, false);
    assert.equal(q.state.submits, 1);
});

test('setelah kirim manual tidak ada pemantauan atau pengiriman ulang', async () => {
    const q = setup();
    await q.begin();
    q.quiz.finish();
    q.visible(false); q.wait(30000); q.visible(true);
    q.state.expire();
    assert.equal(q.periods().length, 0);
    assert.equal(q.state.submits, 0);
});

test('jeda sampai batas waktu tidak memasukkan waktu setelah kuis ditutup', async () => {
    const q = setup();
    await q.begin();
    q.state.end = 1800000010000;
    q.visible(false); q.wait(80000); q.visible(true);
    q.state.expire();
    assert.equal(q.periods()[0].until, q.state.end);
    assert.equal(q.periods()[0].returned, false);
    assert.equal(q.state.submits, 1);
});
