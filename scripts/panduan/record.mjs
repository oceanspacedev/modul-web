// Merekam ulang video panduan (public/assets/panduan/video) dari aplikasi demo berisi data contoh.
//
// Sekali saja:
//   1. Salin .env.guide dari rekan atau buat sendiri: APP_ENV=guide, DB_CONNECTION=sqlite,
//      DB_DATABASE=<folder proyek>/storage/guide-demo/database.sqlite, APP_URL=http://127.0.0.1:8010, WAG_TOKEN kosong
//      (WhatsApp hanya disimulasikan), GEMINI_API_KEY kosong.
//   2. npm install (memasang Playwright). Chromium Playwright yang sudah ada di komputer dipakai apa adanya.
//
// Setiap merekam:
//   1. Isi ulang database demo:
//        APP_ENV=guide php -d extension=pdo_sqlite -d extension=sqlite3 artisan migrate:fresh --seed --seeder="Database\Seeders\GuideDemoSeeder" --force
//   2. Jalankan aplikasi demo: php scripts/panduan/serve.php   (port 8010)
//   3. node scripts/panduan/record.mjs            (semua video, berurutan)
//      node scripts/panduan/record.mjs masuk user (hanya video tertentu; urutannya tetap mengikuti daftar)
//
// Video saling berurutan (mis. "soal" memakai pelatihan yang dibuat di video "pelatihan-buat"), jadi rekam semuanya
// dari database yang baru diisi ulang.

import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { Recorder, loginState, sleep, BASE_URL } from './recorder.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const OUT = path.join(ROOT, 'public', 'assets', 'panduan', 'video');
const MANIFEST = path.join(OUT, 'manifest.json');
const PASSWORD = 'panduan123';
const PARTICIPANT_TOKEN = 'demo-portal-andi-saputra';

fs.mkdirSync(OUT, { recursive: true });
const stateDir = fs.mkdtempSync(path.join(os.tmpdir(), 'guide-state-'));
const sessions = {};

async function session(username) {
    sessions[username] ??= await loginState(username, PASSWORD, path.join(stateDir, username + '.json'));
    return sessions[username];
}

async function asUser(username, id, title) {
    return Recorder.start(id, title, { outDir: OUT, storageState: await session(username) });
}

const PHONE = { width: 420, height: 860 };
const ASSETS = path.join(ROOT, 'scripts', 'panduan', 'assets');

/** Jawab kuis di halaman: pilihan per soal sesuai urutan (huruf), lalu isi soal essay. */
async function answerQuiz(rec, choices, essay) {
    const names = await rec.page.$$eval('input[type="radio"][name^="answers["]', (els) => [...new Set(els.map((el) => el.name))]);
    for (const [i, name] of names.entries()) {
        const value = choices[i] ?? 'a';
        const id = await rec.page.locator(`input[name="${name}"][value="${value}"]`).getAttribute('id');
        await rec.click(rec.page.locator(`label[for="${id}"]`), { wait: 450 });
    }
    const essays = rec.page.locator('textarea[name^="answers["]');
    for (let i = 0; i < await essays.count(); i++) {
        await rec.type(essays.nth(i), essay, { delay: 30 });
    }
}

/** Tambah satu soal pilihan ganda lewat dialog Tambah Manual (halaman soal modul, video, dan dokumen). */
async function addMcQuestion(rec, question, options, answer) {
    await rec.click(rec.page.locator('button[data-target="#addQuestionModal"]').first(), { wait: 900 });
    const modal = '#addQuestionModal';
    await rec.type(`${modal} textarea[name="question"]`, question, { delay: 30 });
    for (const [i, text] of options.entries()) {
        await rec.type(`${modal} input[name="option_${'abcd'[i]}"]`, text, { delay: 25 });
    }
    await rec.select(`${modal} select[name="correct_answer"]`, answer);
    await rec.clickAndWait(`${modal} button[type="submit"]`, { wait: 1400 });
}

/** Nyalakan saklar pretest/posttest di kotak Aturan Kuis bila belum menyala. */
async function quizOn(rec, phases) {
    for (const phase of phases) {
        if (!(await rec.page.locator('#quiz_' + phase).isChecked())) {
            await rec.click(`label[for="quiz_${phase}"]`, { wait: 600 });
        }
    }
}

/** PDF satu halaman untuk contoh unggah dokumen. */
function samplePdf(title) {
    const stream = `BT /F1 22 Tf 72 720 Td (${title}) Tj ET`;
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    let pdf = '%PDF-1.4\n';
    const offsets = objects.map((object, i) => {
        const offset = pdf.length;
        pdf += `${i + 1} 0 obj\n${object}\nendobj\n`;
        return offset;
    });
    const xref = pdf.length;
    pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n` + offsets.map((o) => String(o).padStart(10, '0') + ' 00000 n \n').join('');
    pdf += `trailer << /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
    return Buffer.from(pdf);
}

const SAMPLE_PDF = { name: 'SOP Penanganan Chat Pelanggan.pdf', mimeType: 'application/pdf', buffer: samplePdf('SOP Penanganan Chat Pelanggan') };

/** Daftar video: id dipakai sebagai nama file dan dirujuk halaman panduan. */
const VIDEOS = [
    {
        id: 'masuk',
        title: 'Masuk dan mengenal menu',
        async record() {
            const rec = await Recorder.start(this.id, this.title, { outDir: OUT });
            await rec.open('/');
            await rec.step('Buka alamat aplikasi, isi Username dan Kata sandi');
            await rec.type('#pwdUsername', 'admin');
            await rec.type('#password', PASSWORD, { delay: 70 });
            await rec.step('Klik Masuk');
            await rec.clickAndWait('form[action="/login"] button[type="submit"]', { wait: 900 });
            await rec.poster();
            await rec.step('Menu ada di kiri; yang tampil mengikuti hak akses jabatan Anda', { hold: 600 });
            for (const label of ['Video Materi', 'Dokumen', 'Rekap Nilai', 'Kategori Dokumen']) {
                await rec.moveTo(rec.menu(label));
                await sleep(450);
            }
            await rec.step('Klik Pelatihan untuk membuka submenunya');
            await rec.click(rec.menu('Pelatihan'), { wait: 900 });
            await rec.step('Ikon lonceng: hasil import, export, dan proses lain masuk ke sini');
            await rec.click('.notification-toggle', { wait: 1400 });
            await rec.click('.notification-toggle', { wait: 400 });
            await rec.step('Ganti tampilan terang atau gelap');
            await rec.click('[data-theme-toggle]', { wait: 1300 });
            await rec.click('[data-theme-toggle]', { wait: 900 });
            await rec.step('Menu nama Anda: Panduan Penggunaan dan tombol Keluar');
            await rec.click('.user-menu-toggle', { wait: 1500 });
            await rec.click(rec.page.locator('.user-menu button', { hasText: 'Keluar' }), { wait: 300 });
            await rec.page.waitForLoadState('networkidle');
            await rec.refreshCaption();
            await sleep(900);
            return rec.finish();
        },
    },
    {
        id: 'dashboard',
        title: 'Dashboard',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/dashboard');
            await rec.poster();
            await rec.step('Dashboard merangkum data sesuai hak akses Anda');
            await rec.moveTo(rec.page.getByRole('link', { name: /Isi Daily/ }).first());
            await sleep(600);
            await rec.step('Gulir untuk melihat ringkasan pelatihan, video, dokumen, dan user');
            await rec.scroll(rec.page.locator('.stat-tile').first(), { wait: 900 });
            await rec.step('Klik kartu ringkasan untuk langsung membuka halamannya');
            for (const i of [0, 1, 2]) {
                await rec.moveTo(rec.page.locator('a.stat-tile').nth(i));
                await sleep(500);
            }
            await rec.clickAndWait(rec.page.locator('a.stat-tile').nth(1), { wait: 1500 });
            return rec.finish();
        },
    },
    {
        id: 'master-data',
        title: 'Mengisi master data',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/dashboard');
            await rec.step('Buka Pengaturan, Master Data, lalu Area');
            await rec.click(rec.menu('Master Data'), { wait: 700 });
            await rec.clickAndWait(rec.menu('Area'));
            await rec.poster();
            await rec.step('Klik Tambah Area, isi namanya, lalu Simpan');
            await rec.click(rec.page.getByRole('button', { name: 'Tambah Area' }).first(), { wait: 900 });
            await rec.type('#addArea #name', 'PT Samudra Energi');
            await rec.clickAndWait('#addArea button[type="submit"]', { wait: 1500 });
            await rec.step('Cari data lewat kotak pencarian; hasilnya muncul sendiri');
            await rec.search('energi');
            await rec.step('Klik Edit untuk mengubah nama');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Edit', exact: true }));
            await rec.type('#name', 'PT Samudra Energi Terbarukan');
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan Perubahan' }), { wait: 1300 });
            await rec.step('Divisi: pilih Area dan Kepala Divisi juga');
            await rec.clickAndWait(rec.menu('Divisi'));
            await rec.click(rec.page.getByRole('button', { name: 'Tambah Divisi' }).first(), { wait: 900 });
            await rec.type('#addDivisi #name', 'Pengadaan');
            await rec.select2('#addDivisi #area_id', 'PT Samudra Logistik');
            await rec.select2('#addDivisi #manager_id', 'HENDRA WIJAYA');
            await rec.clickAndWait('#addDivisi button[type="submit"]', { wait: 1600 });
            await rec.note('Posisi dan Tipe Dokumen diisi dengan cara yang sama.', 2200);
            return rec.finish();
        },
    },
    {
        id: 'user',
        title: 'Menambah dan mengelola user',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/user');
            await rec.poster();
            await rec.step('Buka Pengaturan, User, lalu klik Tambah User');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Tambah User' }));
            await rec.step('Isi data karyawan; kolom bertanda * wajib diisi');
            await rec.type('#employee_id', 'SN.101');
            await rec.type('#nama_lengkap', 'Laras Ayuningtyas');
            await rec.type('#no_hp', '081234500101');
            await rec.select2('#area_id', 'PT Samudra Logistik');
            await rec.select2('#divisi_id', 'Customer Service');
            await rec.select2('#role_id', 'STAFF');
            await rec.select2('#approval_id', 'HENDRA WIJAYA');
            await rec.step('Isi Username dan Password untuk login, lalu Simpan');
            await rec.type('#username', 'laras');
            await rec.type('#password', 'Rahasia123', { delay: 60 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan', exact: true }), { wait: 1500 });
            await rec.step('Saring per Divisi atau cari nama, ID, dan No. HP');
            await rec.select2('select[name="divisi_id"]', 'Customer Service');
            await rec.page.waitForLoadState('networkidle');
            await rec.refreshCaption();
            await sleep(1200);
            await rec.step('Arsipkan user yang sudah keluar; datanya tetap tersimpan');
            const row = rec.page.locator('tbody tr', { hasText: 'LARAS AYUNINGTYAS' });
            await rec.click(row.getByRole('button', { name: 'Arsipkan' }), { wait: 300 });
            await rec.confirm({ wait: 1300 });
            await rec.step('Tab Arsip: klik Aktifkan untuk mengembalikan');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Arsip', exact: true }));
            await rec.click(rec.page.locator('tbody tr', { hasText: 'LARAS AYUNINGTYAS' }).getByRole('button', { name: 'Aktifkan' }), { wait: 300 });
            await rec.confirm({ wait: 1500 });
            return rec.finish();
        },
    },
    {
        id: 'jabatan',
        title: 'Jabatan dan hak akses',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/roles');
            await rec.poster();
            await rec.step('Jabatan menentukan menu yang bisa dibuka. Klik Tambah Jabatan');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Tambah Jabatan' }).first());
            await rec.type('#name', 'SUPERVISOR GUDANG');
            await rec.type('#level', '25');
            await rec.step('Centang fitur yang boleh dibuka jabatan ini');
            for (const id of ['#perm_view-dashboard', '#perm_view-videos', '#perm_view-my-trainings', '#perm_view-learning-modules']) {
                const box = rec.page.locator(`label[for="${id.slice(1)}"]`);
                if (await box.count()) await rec.click(box, { wait: 350 });
            }
            await rec.step('Klik Simpan');
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan', exact: true }), { wait: 1300 });
            await rec.step('Tab Penetapan Jabatan Pengguna: ganti jabatan per orang');
            await rec.click('#users-tab', { wait: 900 });
            const row = rec.page.locator('#userRoleTable tbody tr', { hasText: 'JOKO SUSILO' });
            await rec.scroll(row);
            await rec.select2(`#userRoleTable tbody tr:has-text("JOKO SUSILO") select[name="role"]`, 'SUPERVISOR GUDANG');
            await rec.clickAndWait(row.getByRole('button', { name: 'Simpan' }), { wait: 1500 });
            await rec.note('Centang Trainer di form user agar ia bisa mengelola pelatihan tanpa ganti jabatan.', 2400);
            return rec.finish();
        },
    },
    {
        id: 'pelatihan-buat',
        title: 'Membuat pelatihan',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/training');
            await rec.poster();
            await rec.step('Buka Pelatihan, Jadwal Pelatihan, lalu klik Tambah Pelatihan');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Tambah Pelatihan' }).first());
            await rec.step('Info pelatihan: isi judul, pemateri, tanggal, dan jam');
            await rec.type('#title', 'Keselamatan Kerja di Gudang');
            await rec.select2('#trainer_id', 'BAGUS PRATAMA');
            await rec.moveTo('#training_date');
            await rec.page.fill('#training_date', '2026-12-08');
            await sleep(400);
            await rec.page.fill('#start_time', '13:00');
            await rec.page.fill('#end_time', '15:00');
            await sleep(400);
            await rec.step('Pilih platform. Kosongkan (Tatap muka) bila pelatihan offline');
            await rec.select2('#meeting_platform', 'Zoom', { search: false });
            await rec.type('#meeting_link', 'https://zoom.us/j/9876543210', { delay: 25 });
            await rec.click('[data-nav-next]', { wait: 900 });
            await rec.step('Langkah peserta: nyalakan pretest, presensi, evaluasi, posttest sesuai kebutuhan');
            await rec.click('label[for="quiz_pretest"]', { wait: 700 });
            await rec.click('label[for="has_evaluation"]', { wait: 900 });
            await rec.click('[data-nav-next]', { wait: 900 });
            await rec.step('Peserta & materi: saring per divisi lalu Pilih semua, atau cari nama');
            await rec.select2('#filterDivisi', 'Operasional');
            await rec.click('#btnSelectAll', { wait: 800 });
            await rec.select2('#filterDivisi', 'Semua Divisi', { search: false });
            await rec.type('#searchParticipant', 'andi', { delay: 90 });
            await rec.click(rec.page.locator('#participantList label', { hasText: 'ANDI SAPUTRA' }), { wait: 900 });
            await rec.step('Simpan. Undangan WhatsApp terkirim ke peserta, lalu lanjut membuat soal');
            await rec.clickAndWait('[data-summary-submit]', { wait: 1800 });
            return rec.finish();
        },
    },
    {
        id: 'soal',
        title: 'Membuat soal kuis',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/training');
            await rec.step('Buka detail pelatihan, lalu klik Soal Kuis');
            await rec.clickAndWait(rec.page.locator('tbody tr', { hasText: 'Keselamatan Kerja di Gudang' }).getByRole('link', { name: 'Detail' }));
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Soal Kuis/ }).first());
            await rec.poster();
            await rec.step('Tambah Manual: tulis pertanyaan, isi pilihan, pilih kunci jawaban');
            await rec.click(rec.page.getByRole('button', { name: 'Tambah Manual' }).first(), { wait: 900 });
            const modal = '#addQuestionModal';
            await rec.type(`${modal} textarea[name="question"]`, 'Alat apa yang wajib dipakai saat masuk area gudang?', { delay: 35 });
            const options = ['Helm dan sepatu safety', 'Sandal', 'Topi biasa', 'Tidak perlu apa-apa'];
            for (const [i, text] of options.entries()) {
                await rec.type(`${modal} input[name="option_${'abcd'[i]}"]`, text, { delay: 30 });
            }
            await rec.select(`${modal} select[name="correct_answer"]`, 'a');
            await rec.step('Klik Simpan Soal');
            await rec.clickAndWait(`${modal} button[type="submit"]`, { wait: 1500 });
            await rec.step('Banyak soal sekaligus: Import, lalu Import Teks Cepat');
            await rec.click(rec.page.getByRole('button', { name: /Import/ }).first(), { wait: 700 });
            await rec.click(rec.page.getByText('Import Teks Cepat').first(), { wait: 900 });
            await rec.step('Tempel soal sesuai format; klik Isi Contoh untuk melihat formatnya');
            await rec.click('#btnInsertSample', { wait: 1500 });
            await rec.clickAndWait('#importTextModal button[type="submit"]', { wait: 1800 });
            await rec.note('Soal juga bisa diimpor dari Excel, atau dibuat AI dari dokumen materi.', 2400);
            return rec.finish();
        },
    },
    {
        id: 'sesi',
        title: 'Menjalankan sesi pelatihan',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/training');
            await rec.step('Buka detail pelatihan yang sedang berjalan');
            await rec.clickAndWait(rec.page.locator('tbody tr', { hasText: 'Pelayanan Pelanggan Prima' }).getByRole('link', { name: 'Detail' }));
            await rec.poster();
            await rec.step('Buka tab Kontrol sesi untuk membuka tiap langkah peserta');
            await rec.clickAndWait('[data-training-section="kontrol-sesi"]', { wait: 900 });
            const openPhase = async (label, minutes) => {
                await rec.click(rec.page.getByRole('button', { name: label, exact: true }).first(), { wait: 900 });
                if (minutes) {
                    await rec.click('label[for="closeModeMinutes"]', { wait: 300 });
                    await rec.type('#phaseTimeModal input[name="close_minutes"]', String(minutes));
                } else {
                    await rec.click('label[for="closeModeNone"]', { wait: 300 });
                }
                await rec.clickAndWait('#phaseTimeModalSubmit', { wait: 1300 });
            };
            await rec.step('Buka Presensi: pilih dibuka sekarang dan kapan ditutup');
            await openPhase('Buka Presensi', 30);
            await rec.step('Buka Pretest sebelum materi dimulai');
            await openPhase('Buka Pretest', 15);
            await rec.step('Butuh waktu lebih? Klik +5 menit atau Atur waktu');
            await rec.clickAndWait(rec.page.getByRole('button', { name: '+5 menit' }).first(), { wait: 1300 });
            await rec.step('Setelah materi: Buka Evaluasi lalu Buka Kuis (posttest)');
            await openPhase('Buka Evaluasi', 0);
            await openPhase('Buka Kuis', 20);
            await rec.step('Tab Peserta: pantau kehadiran dan nilai, cari nama peserta');
            await rec.clickAndWait('[data-training-section="peserta"]', { wait: 1000 });
            await rec.search('andi', { input: '.training-roster-search input[type="search"]' });
            await rec.step('Kelola peserta: tambah peserta atau kirim ulang undangan WhatsApp');
            await rec.click(rec.page.getByRole('button', { name: 'Kelola peserta' }), { wait: 1600 });
            await rec.page.keyboard.press('Escape');
            await sleep(500);
            return rec.finish();
        },
    },
    {
        id: 'portal-peserta',
        title: 'Portal peserta pelatihan',
        async record() {
            const rec = await Recorder.start(this.id, this.title, { outDir: OUT, viewport: PHONE });
            const portal = '/training/portal/' + PARTICIPANT_TOKEN;
            await rec.open(portal);
            await rec.poster();
            await rec.step('Buka link pribadi dari WhatsApp. Langkah tampil berurutan');
            await rec.scrollBy(260);
            await rec.step('Pretest: ketuk Mulai Pretest');
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Mulai Pretest' }));
            await rec.step('Pilih jawaban tiap soal, lalu Kirim Jawaban');
            await answerQuiz(rec, ['a', 'c', 'c', 'b']);
            await rec.clickAndWait('#btnSubmitQuiz', { wait: 1800 });
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Kembali ke Halaman Pelatihan/ }));
            await rec.step('Presensi: ketuk Saya Hadir');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Saya Hadir/ }).first(), { wait: 1500 });
            await rec.step('Form evaluasi: isi penilaian, lalu Kirim');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Isi Form Evaluasi/ }).first());
            const groups = await rec.page.$$eval('.rating-option input[type="radio"]', (els) => [...new Set(els.map((el) => el.name))]);
            for (const name of groups) {
                await rec.click(rec.page.locator(`.rating-option:has(input[name="${name}"][value="5"])`), { wait: 250 });
            }
            await rec.clickAndWait('#btnSubmitEvaluation', { wait: 1500 });
            await rec.step('Posttest: kerjakan setelah materi selesai');
            await rec.goto(portal);
            await rec.scroll(rec.page.getByRole('link', { name: /Kerjakan Kuis|Mulai Kerjakan Kuis|Mulai Posttest/ }).first());
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Kerjakan Kuis|Mulai Kerjakan Kuis|Mulai Posttest/ }).first());
            await answerQuiz(rec, ['a', 'b', 'c', 'b'], 'Saya dengarkan keluhannya sampai selesai, minta maaf, lalu tawarkan solusi.');
            await rec.clickAndWait('#btnSubmitQuiz', { wait: 2000 });
            await rec.step('Nilai tampil setelah mengirim; essay dinilai pemateri');
            await rec.scrollBy(300, { wait: 1500 });
            return rec.finish();
        },
    },
    {
        id: 'pelatihan-saya',
        title: 'Pelatihan Saya',
        async record() {
            const rec = await asUser('andi', this.id, this.title);
            await rec.open('/my-trainings');
            await rec.poster();
            await rec.step('Pelatihan Saya: semua pelatihan yang Anda ikuti beserta statusnya');
            await rec.moveTo(rec.page.locator('tbody tr').first());
            await sleep(800);
            await rec.step('Klik tombolnya untuk membuka portal, sama seperti link dari WhatsApp');
            await rec.moveTo(rec.page.locator('a[href*="/training/portal/"]').first());
            await sleep(1600);
            return rec.finish();
        },
    },
    {
        id: 'setelah-sesi',
        title: 'Setelah sesi: nilai, status, dan ekspor',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/training');
            await rec.clickAndWait(rec.page.locator('tbody tr', { hasText: 'Pelayanan Pelanggan Prima' }).getByRole('link', { name: 'Detail' }));
            await rec.poster();
            await rec.step('Nilai essay: Aksi pada peserta, lalu Lembar Jawaban');
            await rec.search('andi', { input: '.training-roster-search input[type="search"]' });
            const row = rec.page.locator('tbody tr', { hasText: 'ANDI SAPUTRA' });
            await rec.click(row.getByRole('button', { name: 'Aksi' }), { wait: 800 });
            await rec.click(rec.page.locator('.answer-sheet-link', { hasText: 'Review Essay' }).first(), { wait: 1800 });
            await rec.step('Isi Nilai Essay lalu Simpan Nilai');
            const score = rec.page.locator('#answerSheetModal input[name="essay_score"]');
            await rec.scroll(score, { wait: 800 });
            await rec.type(score, '85');
            await rec.clickAndWait(rec.page.locator('#answerSheetModal button', { hasText: 'Simpan Nilai' }), { wait: 1500 });
            await rec.step('Tab Evaluasi: lihat hasil form evaluasi peserta');
            await rec.clickAndWait('[data-training-section="hasil-evaluasi"]', { wait: 1500 });
            await rec.scrollBy(350, { wait: 1200 });
            await rec.step('Selesai sesi: ubah status menjadi Selesai');
            await rec.clickAndWait('[data-training-section="kontrol-sesi"]', { wait: 700 });
            await rec.select('#training-session-status', 'completed');
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan status' }), { wait: 1300 });
            await rec.step('Opsi pelatihan, Ekspor rekap. File dikirim ke menu Notifikasi');
            await rec.click(rec.page.getByRole('button', { name: 'Opsi pelatihan' }), { wait: 800 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Ekspor rekap' }), { wait: 1500 });
            await rec.click('.notification-toggle', { wait: 1300 });
            await rec.clickAndWait(rec.page.getByText('Lihat semua notifikasi'), { wait: 1500 });
            return rec.finish();
        },
    },
    {
        id: 'rekap-nilai',
        title: 'Rekap Nilai',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/rekap-nilai');
            await rec.poster();
            await rec.step('Pilih rentang tanggal kegiatan');
            await rec.moveTo('#from');
            await rec.page.fill('#from', '2026-11-01');
            await rec.page.fill('#to', '2026-11-30');
            await sleep(600);
            await rec.step('Saring per divisi dan pilih jenis nilai yang ikut diekspor');
            await rec.select2('#divisi_id', 'Customer Service');
            await rec.click(rec.page.locator('label[for^="section_"]').nth(1), { wait: 500 });
            await rec.click(rec.page.locator('label[for^="section_"]').nth(1), { wait: 500 });
            await rec.step('Klik Export Excel; filenya dikirim ke menu Notifikasi');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Export Excel/ }), { wait: 1800 });
            return rec.finish();
        },
    },
    {
        id: 'notifikasi',
        title: 'Notifikasi',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/dashboard');
            await rec.poster();
            await rec.step('Ikon lonceng menampilkan kabar terbaru: hasil import, export, dan proses lain');
            await rec.click('.notification-toggle', { wait: 1400 });
            await rec.step('Klik Lihat semua notifikasi');
            await rec.clickAndWait(rec.page.getByText('Lihat semua notifikasi'), { wait: 1000 });
            await rec.step('Unduh file hasil export di sini; tersedia 7 hari');
            await rec.moveTo(rec.page.locator('a[href*="/download"]').first());
            await sleep(1200);
            await rec.step('Hapus notifikasi yang sudah tidak perlu');
            await rec.click(rec.page.locator('button[aria-label="Hapus notifikasi"]').last(), { wait: 300 });
            await rec.confirm({ wait: 1400 });
            return rec.finish();
        },
    },
    {
        id: 'video-materi',
        title: 'Menambah video materi',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/video');
            await rec.poster();
            await rec.step('Buka Video Materi, lalu klik Tambah Video');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Tambah Video/ }).first());
            await rec.type('#title', 'Etika Menelepon Pelanggan');
            await rec.step('Upload file video, atau pilih Link Video (YouTube, Google Drive, Vimeo)');
            await rec.moveTo('#labelOptionLink');
            await sleep(500);
            await rec.click('#labelOptionFile', { wait: 500 });
            await rec.moveTo(rec.page.locator('.file-dropzone').first());
            await rec.page.locator('input[name="video_file"]').setInputFiles(path.join(ASSETS, 'contoh-video.webm'));
            await sleep(900);
            await rec.step('Cover boleh dikosongkan; dibuat otomatis');
            await rec.moveTo(rec.page.locator('.file-dropzone').nth(1));
            await rec.page.locator('input[name="thumbnail"]').setInputFiles(path.join(ASSETS, 'cover-menelepon.jpg'));
            await sleep(900);
            await rec.step('Mau ada kuis? Nyalakan Pretest dan/atau Posttest');
            await rec.scroll('#quiz_pretest', { wait: 500 });
            await quizOn(rec, ['pretest', 'posttest']);
            await rec.step('Klik Simpan, lalu tambahkan soalnya');
            await rec.clickAndWait('#submitBtn', { wait: 1500 });
            await addMcQuestion(rec, 'Salam pembuka telepon yang tepat adalah?', ['Halo, siapa ini?', 'Selamat pagi, dengan Samudra, ada yang bisa kami bantu?', 'Ya?', 'Langsung ke inti'], 'b');
            await rec.step('Kuis aktif setelah ada soal. Video tampil di galeri');
            await rec.clickAndWait(rec.menu('Video Materi'), { wait: 1800 });
            return rec.finish();
        },
    },
    {
        id: 'dokumen',
        title: 'Menambah dokumen',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/document');
            await rec.poster();
            await rec.step('Buka Dokumen, lalu klik Tambah Dokumen');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Tambah Dokumen/ }).first());
            await rec.step('Pilih file PDF, lalu tipe, jabatan, dan divisi yang boleh membuka');
            await rec.moveTo('.file-dropzone');
            await rec.page.locator('input.file-dropzone-input[name="file"]').setInputFiles(SAMPLE_PDF);
            await sleep(1000);
            await rec.select2('#document_type', 'SOP');
            await rec.select2('#role_id', 'STAFF');
            await rec.select2('#divisi_id', 'Customer Service');
            await rec.step('Opsional: nyalakan Posttest agar pembaca mengerjakan kuis');
            await rec.scroll('#quiz_posttest', { wait: 500 });
            await quizOn(rec, ['posttest']);
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan', exact: true }), { wait: 1500 });
            await addMcQuestion(rec, 'Berapa lama batas waktu membalas chat pelanggan?', ['5 menit', '1 jam', '1 hari', 'Tidak ada batas'], 'a');
            await rec.step('Kelola lewat Aksi: edit untuk versi baru, riwayat versi, nonaktifkan');
            await rec.clickAndWait(rec.menu('Dokumen'), { wait: 900 });
            const row = rec.page.locator('tbody tr', { hasText: 'SOP Penanganan Chat Pelanggan' });
            await rec.click(row.getByRole('button', { name: 'Aksi' }), { wait: 1800 });
            await rec.page.keyboard.press('Escape');
            return rec.finish();
        },
    },
    {
        id: 'modul',
        title: 'Membuat modul belajar',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/learning-module');
            await rec.poster();
            await rec.step('Buka Modul Belajar, Kelola Modul, lalu Tambah Modul');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Tambah Modul/ }).first());
            await rec.type('#title', 'Komunikasi dengan Pelanggan');
            await rec.type('#description', 'Belajar mandiri: menelepon, membalas chat, dan menangani keluhan.', { delay: 20 });
            await rec.step('Cari video atau dokumen lalu tambahkan; urutan daftar = urutan belajar');
            await rec.select2('#materialPicker', 'Menangani Keluhan');
            await rec.select2('#materialPicker', 'SOP Pelayanan');
            await rec.step('Pilih sasaran divisi/jabatan; kosongkan untuk semua');
            await rec.select2('#divisi_ids', 'Customer Service');
            await rec.step('Klik Simpan & Lanjut, lalu buat soalnya');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Simpan & Lanjut/ }), { wait: 1300 });
            await addMcQuestion(rec, 'Apa yang dilakukan setelah keluhan selesai?', ['Dicatat di sistem', 'Dihapus', 'Dibiarkan', 'Dikirim ke media sosial'], 'a');
            await rec.step('Klik Publikasikan Modul agar muncul di Modul Saya peserta');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Publikasikan Modul/ }).first(), { wait: 1600 });
            return rec.finish();
        },
    },
    {
        id: 'modul-saya',
        title: 'Mengerjakan modul belajar (peserta)',
        async record() {
            const rec = await asUser('andi', this.id, this.title);
            await rec.open('/modul-saya');
            await rec.poster();
            await rec.step('Buka Modul Belajar, Modul Saya, lalu pilih modul');
            await rec.clickAndWait(rec.page.locator('a.btn', { hasText: /Mulai|Lanjutkan|Buka/ }).first());
            await rec.step('Kerjakan pretest dulu');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Pretest/ }).first());
            await answerQuiz(rec, ['b', 'b', 'c']);
            await rec.clickAndWait('#btnSubmit', { wait: 1600 });
            await rec.step('Pelajari materi berurutan: tonton video sampai selesai');
            await rec.goto('/modul-saya');
            await rec.clickAndWait(rec.page.locator('a.btn', { hasText: /Mulai|Lanjutkan|Buka/ }).first());
            await rec.clickAndWait(rec.page.getByRole('link', { name: 'Tonton Video' }).first());
            await rec.click('#materialVideo', { wait: 300 });
            await rec.page.evaluate(() => document.getElementById('materialVideo')?.play());
            await sleep(7000);
            await rec.step('Buka dokumen materi; dokumen terbuka di tab baru');
            await rec.goto('/modul-saya');
            await rec.clickAndWait(rec.page.locator('a.btn', { hasText: /Mulai|Lanjutkan|Buka/ }).first());
            const [popup] = await Promise.all([
                rec.context.waitForEvent('page'),
                rec.click(rec.page.locator('a.open-document').first(), { wait: 300 }),
            ]);
            await sleep(1500);
            await popup.close();
            await rec.page.reload({ waitUntil: 'networkidle' });
            await rec.refreshCaption();
            await sleep(900);
            await rec.step('Semua materi selesai: kerjakan posttest');
            await rec.scroll(rec.page.getByRole('link', { name: /Posttest/ }).first());
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Posttest/ }).first());
            await answerQuiz(rec, ['b', 'a', 'c']);
            await rec.clickAndWait('#btnSubmit', { wait: 1800 });
            await rec.step('Nilai dan status lulus tampil setelah mengirim');
            await rec.scrollBy(300, { wait: 1500 });
            return rec.finish();
        },
    },
    {
        id: 'kategori-dokumen',
        title: 'Kategori Dokumen',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/kategori-dokumen');
            await rec.poster();
            await rec.step('Kategori Dokumen: jenis dokumen yang bisa diminta beserta tahapannya');
            await rec.moveTo(rec.page.locator('tbody tr').first());
            await sleep(700);
            await rec.step('Klik Edit untuk mengatur PIC bawaan dan tahapan');
            const row = rec.page.locator('tbody tr', { hasText: 'Standard Operating Procedure' }).first();
            await rec.clickAndWait(row.getByRole('link', { name: 'Edit' }));
            await rec.select2('#pic_user_id', 'DEWI LESTARI');
            await rec.scroll('#stageList', { wait: 900 });
            await rec.moveTo('#addStage');
            await sleep(700);
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan Perubahan' }), { wait: 1300 });
            await rec.step('Tombol Form mengatur kolom yang diisi pemohon');
            await rec.goto('/kategori-dokumen');
            await rec.moveTo(rec.page.locator('tbody tr', { hasText: 'Standard Operating Procedure' }).first().getByRole('link', { name: 'Form' }));
            await sleep(1500);
            return rec.finish();
        },
    },
    {
        id: 'permintaan',
        title: 'Mengajukan permintaan dokumen',
        async record() {
            const rec = await asUser('dewi', this.id, this.title);
            await rec.open('/permintaan-saya');
            await rec.poster();
            await rec.step('Buka Permintaan Dokumen, lalu ajukan permintaan baru');
            await rec.clickAndWait(rec.page.locator('a.btn[href*="permintaan-dokumen"]').first());
            await rec.step('Identitas terisi dari akun Anda; lengkapi Departemen');
            await rec.select2('#departemen', 'Human Capital Management');
            await rec.click('#nextStep', { wait: 900 });
            await rec.step('Pilih kategori dokumen, lalu isi detailnya');
            await rec.click('label[for="kategori-1"]', { wait: 900 });
            await rec.type('input[name="proses[0][judul]"]', 'Penerimaan tamu di kantor depan', { delay: 35 });
            await rec.type('textarea[name="proses[0][tujuan]"]', 'Menyeragamkan cara resepsionis menerima dan mencatat tamu.', { delay: 20 });
            await rec.click(rec.page.locator('[data-process] label', { hasText: 'Medium' }).first(), { wait: 600 });
            await rec.step('Klik Kirim pengajuan. Simpan kodenya untuk melacak status');
            await rec.clickAndWait('#submitRequest', { wait: 2200 });
            await rec.scrollBy(250, { wait: 1200 });
            return rec.finish();
        },
    },
    {
        id: 'permintaan-masuk',
        title: 'Memproses permintaan masuk',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/permintaan');
            await rec.poster();
            await rec.step('Permintaan Masuk: semua pengajuan masuk ke sini. Klik kodenya');
            await rec.clickAndWait(rec.page.locator('tbody tr a').first());
            await rec.step('Tentukan PIC dan prioritas tiap dokumen, lalu klik Proses');
            const pic = rec.page.locator('select[name$="[pic_user_id]"]').first();
            const picId = await pic.getAttribute('id');
            await rec.select2('#' + picId, 'DEWI LESTARI');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Proses/ }).first(), { wait: 1600 });
            await rec.step('Tulis komentar untuk pemohon bila perlu');
            await rec.type('#commentBody', 'Draf pertama kami kirim Jumat ini.', { delay: 30 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Kirim komentar/ }), { wait: 1400 });
            return rec.finish();
        },
    },
    {
        id: 'builder',
        title: 'Menyusun dokumen dengan Dokumen Builder',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/dokumen-builder');
            await rec.poster();
            await rec.step('Dokumen Builder: klik Buat Dokumen, lalu pilih jenisnya');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Buat Dokumen/ }).first());
            await rec.clickAndWait(rec.page.locator('a.builder-category', { hasText: 'SOP' }).first());
            await rec.step('Jawab pertanyaan singkat tentang dokumennya');
            const samples = ['Penerimaan Tamu Kantor', null, 'Tamu tercatat rapi dan diantar ke ruang tunggu dengan aman.'];
            for (const text of samples) {
                const field = rec.page.locator('[name^="answers["]:visible').first();
                if (text && !(await field.inputValue())) await rec.type(field, text, { delay: 25 });
                await rec.click(rec.page.locator('button:visible', { hasText: /^\s*Lanjut\s*$/ }).first(), { wait: 700 });
            }
            await rec.page.evaluate(() => {
                document.querySelectorAll('[name^="answers["][required]').forEach((el) => { if (!el.value) el.value = 'Contoh isi untuk panduan'; });
            });
            await rec.step('Klik Susun dengan AI, atau Isi Manual bila AI belum aktif');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Isi Manual|Susun dengan AI/ }).first(), { wait: 1500 });
            await rec.step('Isi atau rapikan tiap bagian di editor, lalu Simpan & Pratinjau');
            await rec.type(rec.page.locator('textarea:visible').first(), 'Menjelaskan cara menerima, mencatat, dan mengantar tamu kantor dengan ramah dan aman.', { delay: 18 });
            await rec.type(rec.page.locator('textarea:visible').nth(1), 'Berlaku untuk resepsionis dan petugas keamanan di kantor pusat.', { delay: 18 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: 'Simpan & Pratinjau' }), { wait: 1600 });
            await rec.step('Unduh Word atau Cetak / PDF dari halaman pratinjau');
            await rec.moveTo(rec.page.getByRole('link', { name: /Word/ }).first());
            await sleep(1500);
            return rec.finish();
        },
    },
    {
        id: 'approval-dokumen',
        title: 'Approval Dokumen',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/dokumen');
            await rec.poster();
            await rec.step('Approval Dokumen: semua dokumen yang sedang ditangani tim OD');
            await rec.click(rec.page.locator('.filter-tabs a').nth(1), { wait: 300 });
            await rec.page.waitForLoadState('networkidle');
            await rec.refreshCaption();
            await sleep(900);
            await rec.step('Ubah status langsung dari kolom Status');
            await rec.click(rec.page.locator('select[data-status-select] + .select2-container').first(), { wait: 1300 });
            await rec.page.keyboard.press('Escape');
            await sleep(400);
            await rec.step('Dokumen di luar permintaan? Klik Tambah Dokumen');
            await rec.click(rec.page.getByRole('button', { name: /Tambah Dokumen/ }).first(), { wait: 900 });
            await rec.type('#addDocumentModal #title', 'Kebijakan Lembur Karyawan', { delay: 30 });
            await rec.clickAndWait('#addDocumentModal button[type="submit"]', { wait: 1400 });
            await rec.step('Klik Edit untuk mengubah detail dan melihat aktivitas terkait');
            await rec.moveTo(rec.page.locator('tbody tr', { hasText: 'Kebijakan Lembur Karyawan' }).getByRole('link', { name: 'Edit' }));
            await sleep(1400);
            return rec.finish();
        },
    },
    {
        id: 'daily-report',
        title: 'Mengisi Daily Report',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/daily');
            await rec.poster();
            await rec.step('Daily Report: tulis aktivitas, pilih hasilnya, lalu Tambah');
            await rec.type('#name', 'Review draf SOP Penerimaan Tamu', { delay: 30 });
            await rec.select2('#result', 'On Progress', { search: false });
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Tambah/ }).first(), { wait: 1300 });
            await rec.type('#name', 'Koordinasi jadwal observasi dengan HC', { delay: 30 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Tambah/ }).first(), { wait: 1300 });
            await rec.step('Selesai hari ini? Klik Simpan Laporan');
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Simpan Laporan/ }), { wait: 1500 });
            await rec.step('Buat Teks Laporan untuk dibagikan ke grup');
            await rec.clickAndWait(rec.page.getByRole('link', { name: /Buat Teks Laporan/ }), { wait: 1600 });
            await rec.step('Weekly dan Monthly Report terisi otomatis dari laporan harian');
            await rec.clickAndWait(rec.menu('Weekly Report'), { wait: 2000 });
            return rec.finish();
        },
    },
    {
        id: 'weekly-report',
        title: 'Weekly Report',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/weekly');
            await rec.poster();
            await rec.step('Weekly Report terisi otomatis dari Daily Report tim');
            await rec.scrollBy(200, { wait: 900 });
            await rec.step('Saring per bulan, anggota, minggu, atau status');
            await rec.click(rec.page.locator('select[name="minggu"] + .select2-container').first(), { wait: 1200 });
            await rec.page.keyboard.press('Escape');
            await sleep(400);
            await rec.step('Ekspor ke Excel atau Cetak');
            await rec.moveTo(rec.page.getByRole('button', { name: /Ekspor/ }).first());
            await sleep(700);
            await rec.moveTo(rec.page.getByRole('button', { name: /Cetak/ }).first());
            await sleep(1200);
            return rec.finish();
        },
    },
    {
        id: 'monthly-report',
        title: 'Monthly Report',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/monthly');
            await rec.poster();
            await rec.step('Monthly Report: capaian bulanan tim dari laporan harian');
            await rec.scrollBy(300, { wait: 1200 });
            await rec.step('Ekspor Achievement ke Excel atau Cetak');
            await rec.scrollBy(-300, { wait: 600 });
            await rec.moveTo(rec.page.getByRole('button', { name: /Ekspor/ }).first());
            await sleep(1400);
            return rec.finish();
        },
    },
    {
        id: 'od-pengaturan',
        title: 'Pengaturan OD Report',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/od-report/pengaturan');
            await rec.poster();
            await rec.step('Atur status dokumen: ubah nama, atau tambah status baru');
            await rec.type('input[name="name"][placeholder="Status baru"]', 'Menunggu Tanda Tangan', { delay: 30 });
            await rec.clickAndWait(rec.page.getByRole('button', { name: /Tambah/ }).first(), { wait: 1300 });
            await rec.step('Hubungkan Google Sheets agar Daily Report ikut tersalin');
            await rec.scroll('input[name="sheet_link"]', { wait: 700 });
            await rec.moveTo('input[name="sheet_link"]');
            await sleep(900);
            await rec.step('Unduh Apps Script lalu ikuti petunjuk di halaman ini');
            await rec.moveTo(rec.page.getByRole('link', { name: /Unduh/ }).first());
            await sleep(1500);
            return rec.finish();
        },
    },
    {
        id: 'pengaturan-helpdesk',
        title: 'Pengaturan Helpdesk',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/pengaturan-helpdesk');
            await rec.poster();
            await rec.step('Hubungkan aplikasi Helpdesk: klik Buat kode koneksi');
            // Kode koneksi berisi token akses; disamarkan sejak halaman dimuat, di video cukup terlihat formatnya.
            await rec.context.addInitScript({ content: `document.addEventListener('DOMContentLoaded', () => {
                const code = document.getElementById('helpdesk-code');
                if (code) code.value = 'hd1_' + '•'.repeat(40);
            });` });
            const issue = rec.page.getByRole('button', { name: /Buat kode koneksi/ }).first();
            await rec.moveTo(issue);
            const issued = rec.page.waitForNavigation({ waitUntil: 'networkidle', timeout: 15000 });
            await issue.click();
            // Sudah pernah terhubung: aplikasi meminta konfirmasi dulu.
            const ok = rec.page.locator('#confirmDialog [data-confirm-ok]');
            if (await ok.waitFor({ state: 'visible', timeout: 2500 }).then(() => true, () => false)) {
                await sleep(600);
                await ok.click();
            }
            await issued;
            await rec.refreshCaption();
            await sleep(1300);
            await rec.step('Salin kodenya, lalu tempel di pengaturan aplikasi Helpdesk');
            await rec.moveTo('[data-copy-target="helpdesk-code"]');
            await sleep(1600);
            return rec.finish();
        },
    },
    {
        id: 'pengaturan-ai',
        title: 'Pengaturan AI',
        async record() {
            const rec = await asUser('admin', this.id, this.title);
            await rec.open('/pengaturan-ai');
            await rec.poster();
            await rec.step('Pilih provider AI yang dipakai');
            await rec.click(rec.page.locator('label[for^="provider_"]').first(), { wait: 800 });
            await rec.step('Tempel API key dari provider, lalu klik Tes API key');
            await rec.type(rec.page.locator('input[type="password"][name$="_api_key"]:visible').first(), 'contoh-api-key-anda', { delay: 40 });
            await rec.moveTo(rec.page.locator('[data-ai-test]:visible').first());
            await sleep(900);
            await rec.step('Pilih model, lalu Simpan. Fitur AI aktif setelah tersimpan');
            await rec.moveTo(rec.page.locator('[data-ai-save]').first());
            await sleep(1600);
            return rec.finish();
        },
    },
];

const args = process.argv.slice(2);
const only = args.filter((arg) => !arg.startsWith('--'));

// --fresh: isi ulang database demo sebelum merekam (aplikasi demo boleh tetap berjalan).
if (args.includes('--fresh')) {
    execFileSync('php', ['-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', 'artisan', 'migrate:fresh', '--seed',
        '--seeder=GuideDemoSeeder', '--force'], { cwd: ROOT, env: { ...process.env, APP_ENV: 'guide' }, stdio: 'ignore' });
    console.log('Database demo diisi ulang.');
}
const manifest = fs.existsSync(MANIFEST) ? JSON.parse(fs.readFileSync(MANIFEST, 'utf8')) : {};

for (const video of VIDEOS) {
    if (only.length && !only.includes(video.id)) continue;
    const started = Date.now();
    process.stdout.write(`Merekam ${video.id}... `);
    try {
        const result = await video.record();
        manifest[video.id] = result;
        fs.writeFileSync(MANIFEST, JSON.stringify(manifest, null, 2) + '\n');
        const size = fs.statSync(path.join(OUT, video.id + '.webm')).size;
        console.log(`selesai (${result.duration} dtk, ${(size / 1024 / 1024).toFixed(1)} MB, ${((Date.now() - started) / 1000).toFixed(0)} dtk proses)`);
    } catch (error) {
        console.log('GAGAL');
        console.error(error);
        await Recorder.abortAll();
        process.exitCode = 1;
        break;
    }
}

fs.rmSync(stateDir, { recursive: true, force: true });
console.log('Aplikasi demo: ' + BASE_URL);
