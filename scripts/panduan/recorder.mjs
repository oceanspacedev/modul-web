// Alat bantu merekam video panduan dengan Playwright: kursor yang terlihat, teks langkah di bawah layar, dan
// penanda bab (chapters) yang dipakai halaman panduan untuk lompat ke bagian video.

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

export const BASE_URL = 'http://127.0.0.1:8010';
export const VIEWPORT = { width: 1280, height: 800 };

const PLAYWRIGHT_HOME = path.join(os.homedir(), 'AppData', 'Local', 'ms-playwright');

/** Chromium dan ffmpeg dari instalasi Playwright yang sudah ada di komputer (versi apa pun yang tersedia). */
function findInstalled(prefix, relative) {
    const dirs = fs.existsSync(PLAYWRIGHT_HOME)
        ? fs.readdirSync(PLAYWRIGHT_HOME).filter((name) => name.startsWith(prefix + '-')).sort().reverse()
        : [];
    for (const dir of dirs) {
        const file = path.join(PLAYWRIGHT_HOME, dir, relative);
        if (fs.existsSync(file)) return file;
    }
    return undefined;
}

export const CHROMIUM = process.env.GUIDE_CHROMIUM || findInstalled('chromium', path.join('chrome-win64', 'chrome.exe'));
export const FFMPEG = process.env.GUIDE_FFMPEG || findInstalled('ffmpeg', 'ffmpeg-win64.exe');

// Kursor, efek klik, dan teks langkah disuntikkan ke setiap halaman supaya ikut terekam.
const OVERLAY = `
(() => {
    if (window.__guideOverlay) return;
    window.__guideOverlay = true;
    const install = () => {
        const style = document.createElement('style');
        style.textContent = \`
            #guide-cursor { position: fixed; left: 0; top: 0; width: 22px; height: 22px; z-index: 2147483647; pointer-events: none;
                transform: translate(-3px, -2px); transition: transform .05s linear; filter: drop-shadow(0 1px 2px rgba(0,0,0,.45)); }
            .guide-ripple { position: fixed; width: 34px; height: 34px; margin: -17px 0 0 -17px; border-radius: 50%; z-index: 2147483646;
                pointer-events: none; background: rgba(34,197,94,.35); border: 2px solid rgba(22,163,74,.9); animation: guide-ripple .5s ease-out forwards; }
            @keyframes guide-ripple { from { transform: scale(.4); opacity: 1; } to { transform: scale(1.4); opacity: 0; } }
            #guide-caption { position: fixed; left: 50%; bottom: 22px; transform: translateX(-50%); z-index: 2147483645; pointer-events: none;
                max-width: 82%; padding: 10px 18px; border-radius: 10px; background: rgba(9,9,11,.86); color: #fff;
                font: 600 17px/1.4 Inter, 'Segoe UI', system-ui, sans-serif; text-align: center; box-shadow: 0 6px 20px rgba(0,0,0,.25); }
            #guide-caption:empty { display: none; }
            @media (max-width: 600px) { #guide-caption { max-width: 92%; font-size: 14px; bottom: 14px; padding: 8px 12px; } }
            #guide-caption small { display: block; font-weight: 500; font-size: 13px; color: #86efac; margin-bottom: 2px; letter-spacing: .02em; }
        \`;
        document.documentElement.appendChild(style);
        const cursor = document.createElement('div');
        cursor.id = 'guide-cursor';
        cursor.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22"><path d="M4 2l15 11.5-6.6.9 3.9 7.6-3 1.5-3.9-7.7L4 20z" fill="#fff" stroke="#111" stroke-width="1.4" stroke-linejoin="round"/></svg>';
        const saved = JSON.parse(sessionStorage.getItem('guide-cursor') || '[640,400]');
        cursor.style.transform = 'translate(' + (saved[0] - 3) + 'px,' + (saved[1] - 2) + 'px)';
        document.documentElement.appendChild(cursor);
        const caption = document.createElement('div');
        caption.id = 'guide-caption';
        document.documentElement.appendChild(caption);
        window.__guideSetCaption = (step, text) => {
            sessionStorage.setItem('guide-caption', JSON.stringify([step, text]));
            caption.innerHTML = text ? (step ? '<small>' + step + '</small>' : '') + text : '';
        };
        const current = JSON.parse(sessionStorage.getItem('guide-caption') || '["",""]');
        window.__guideSetCaption(current[0], current[1]);
        document.addEventListener('mousemove', (e) => {
            cursor.style.transform = 'translate(' + (e.clientX - 3) + 'px,' + (e.clientY - 2) + 'px)';
            sessionStorage.setItem('guide-cursor', JSON.stringify([e.clientX, e.clientY]));
        }, true);
        document.addEventListener('mousedown', (e) => {
            const ripple = document.createElement('div');
            ripple.className = 'guide-ripple';
            ripple.style.left = e.clientX + 'px';
            ripple.style.top = e.clientY + 'px';
            document.documentElement.appendChild(ripple);
            setTimeout(() => ripple.remove(), 600);
        }, true);
    };
    if (document.documentElement) install(); else document.addEventListener('DOMContentLoaded', install);
})();
`;

export const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Satu sesi rekaman. Pakai: const rec = await Recorder.start('id', 'Judul'); ...; await rec.finish();
 */
export class Recorder {
    static active = new Set();

    /** Tutup semua browser yang masih terbuka (dipanggil saat rekaman gagal). */
    static async abortAll() {
        for (const rec of Recorder.active) {
            await rec.browser.close().catch(() => {});
            try { fs.rmSync(rec.rawDir, { recursive: true, force: true }); } catch { /* berkas video mentah masih dikunci */ }
        }
        Recorder.active.clear();
    }

    static async start(id, title, { outDir, storageState, colorScheme = 'light', viewport = VIEWPORT } = {}) {
        const rec = new Recorder();
        rec.id = id;
        rec.title = title;
        rec.outDir = outDir;
        rec.rawDir = fs.mkdtempSync(path.join(os.tmpdir(), 'guide-rec-'));
        rec.browser = await chromium.launch({ executablePath: CHROMIUM, headless: true });
        rec.viewport = viewport;
        rec.context = await rec.browser.newContext({
            viewport,
            deviceScaleFactor: 1,
            locale: 'id-ID',
            timezoneId: 'Asia/Jakarta',
            colorScheme,
            storageState,
            recordVideo: { dir: rec.rawDir, size: viewport },
        });
        await rec.context.addInitScript({ content: OVERLAY });
        // Tema terang tetap dipakai walau localStorage menyimpan pilihan lain.
        await rec.context.addInitScript({ content: `try { localStorage.setItem('modul-theme', '${colorScheme}'); } catch (e) {}` });
        rec.page = await rec.context.newPage();
        // Dialog bawaan browser (mis. "Kirimkan seluruh jawaban?") disetujui otomatis; teks langkah menjelaskannya.
        rec.page.on('dialog', (dialog) => sleep(900).then(() => dialog.accept()).catch(() => {}));
        rec.page.setDefaultTimeout(15000);
        rec.videoStart = Date.now();
        rec.trimStart = 0;
        rec.chapters = [];
        rec.stepNumber = 0;
        Recorder.active.add(rec);
        return rec;
    }

    /** Detik sejak awal video yang sudah dipotong. */
    now() {
        return (Date.now() - this.videoStart) / 1000 - this.trimStart;
    }

    /** Buka halaman pertama lalu tandai awal video (layar putih sebelum halaman muncul dipotong). */
    async open(url) {
        await this.page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
        await sleep(300);
        this.trimStart = (Date.now() - this.videoStart) / 1000;
    }

    async goto(url) {
        await this.page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
        await this.refreshCaption();
    }

    async refreshCaption() {
        await this.page.evaluate(() => {
            const current = JSON.parse(sessionStorage.getItem('guide-caption') || '["",""]');
            window.__guideSetCaption?.(current[0], current[1]);
        }).catch(() => {});
    }

    /** Teks langkah di bawah layar sekaligus penanda bab di halaman panduan. */
    async step(text, { chapter = true, hold = 1300 } = {}) {
        this.stepNumber += 1;
        if (process.env.GUIDE_DEBUG) console.log(`  [${this.now().toFixed(1)}s] ${text}`);
        if (chapter) this.chapters.push({ t: Math.max(0, Math.round(this.now() * 10) / 10), label: text });
        await this.page.evaluate(([s, t]) => window.__guideSetCaption?.(s, t), ['Langkah ' + this.stepNumber, text]);
        await sleep(hold);
    }

    async note(text, hold = 1800) {
        await this.page.evaluate((t) => window.__guideSetCaption?.('', t), text);
        await sleep(hold);
    }

    locate(target) {
        return (typeof target === 'string' ? this.page.locator(target) : target).first();
    }

    /** Menu di sidebar kiri berdasarkan teks persisnya. */
    menu(label) {
        return this.page.locator('.main-sidebar .nav-link').filter({ has: this.page.getByText(label, { exact: true }) });
    }

    async moveTo(target) {
        const locator = this.locate(target);
        await locator.scrollIntoViewIfNeeded({ timeout: 8000 });
        const box = await locator.boundingBox({ timeout: 8000 });
        if (!box) throw new Error('Elemen tidak terlihat: ' + target);
        await this.page.mouse.move(box.x + box.width / 2, box.y + Math.min(box.height / 2, 20), { steps: 18 });
        await sleep(250);
    }

    async click(target, { wait = 700 } = {}) {
        await this.moveTo(target);
        await this.locate(target).click();
        await sleep(wait);
    }

    /** Klik lalu tunggu halaman berikutnya selesai dimuat. */
    async clickAndWait(target, { wait = 600 } = {}) {
        await this.moveTo(target);
        await Promise.all([this.page.waitForLoadState('networkidle'), this.locate(target).click()]);
        await this.page.waitForLoadState('networkidle');
        await this.refreshCaption();
        await sleep(wait);
    }

    async type(target, text, { delay = 55, clear = true } = {}) {
        await this.click(target, { wait: 150 });
        if (clear) await this.locate(target).fill('');
        await this.page.keyboard.type(text, { delay });
        await sleep(350);
    }

    async select(target, value, { wait = 500 } = {}) {
        await this.moveTo(target);
        await this.locate(target).selectOption(value);
        await sleep(wait);
    }

    /** Pilih opsi di dropdown Select2 (dropdown yang bisa diketik). */
    async select2(selectSelector, optionText, { search = true } = {}) {
        const container = this.page.locator(`${selectSelector} + .select2-container`).first();
        await this.click(container, { wait: 400 });
        if (search) {
            await this.page.keyboard.type(optionText.slice(0, 12), { delay: 60 });
            await sleep(400);
        }
        const option = this.page.locator('.select2-results__option', { hasText: optionText }).first();
        await this.click(option, { wait: 500 });
    }

    /** Ketik di kotak pencarian; daftar mencari sendiri setelah berhenti mengetik (halaman dimuat ulang). */
    async search(text, { input = 'input[type="search"]', wait = 900 } = {}) {
        await this.moveTo(input);
        await this.locate(input).click();
        await Promise.all([
            this.page.waitForNavigation({ waitUntil: 'networkidle', timeout: 10000 }).catch(() => {}),
            this.page.keyboard.type(text, { delay: 90 }),
        ]);
        await this.page.waitForLoadState('networkidle');
        await this.refreshCaption();
        await sleep(wait);
    }

    /** Setujui dialog konfirmasi aplikasi (data-confirm). */
    async confirm({ wait = 700 } = {}) {
        const ok = this.page.locator('#confirmDialog [data-confirm-ok]');
        await ok.waitFor({ state: 'visible' });
        await sleep(700);
        await this.clickAndWait(ok, { wait });
    }

    async scroll(target, { wait = 600 } = {}) {
        const locator = this.locate(target);
        await locator.evaluate((el) => el.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        await sleep(wait);
    }

    async scrollBy(y, { wait = 700 } = {}) {
        await this.page.evaluate((dy) => window.scrollBy({ top: dy, behavior: 'smooth' }), y);
        await sleep(wait);
    }

    async poster() {
        this.posterAt = this.now();
        await this.page.evaluate(() => window.__guideSetCaption?.('', ''));
        await this.page.screenshot({ path: path.join(this.outDir, this.id + '.jpg'), type: 'jpeg', quality: 80 });
    }

    /** Tutup rekaman, potong awalnya, kompres ke WebM VP9, dan kembalikan data untuk manifest. */
    async finish() {
        await this.note('', 400);
        const duration = this.now();
        const video = this.page.video();
        await this.context.close();
        await this.browser.close();
        Recorder.active.delete(this);
        const raw = await video.path();
        const out = path.join(this.outDir, this.id + '.webm');
        execFileSync(FFMPEG, [
            '-y', '-loglevel', 'error', '-ss', this.trimStart.toFixed(2), '-i', raw,
            '-c:v', 'libvpx-vp9', '-b:v', '0', '-crf', '36', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2',
            '-an', out,
        ]);
        if (!fs.existsSync(path.join(this.outDir, this.id + '.jpg'))) {
            execFileSync(FFMPEG, ['-y', '-loglevel', 'error', '-ss', '1', '-i', out, '-frames:v', '1', path.join(this.outDir, this.id + '.png')]);
        }
        fs.rmSync(this.rawDir, { recursive: true, force: true });
        return {
            id: this.id,
            title: this.title,
            duration: Math.round(duration),
            chapters: this.chapters,
        };
    }
}

/** Masuk sebagai user demo dan simpan sesinya supaya video berikutnya langsung mulai dari dalam aplikasi. */
export async function loginState(username, password, file) {
    const browser = await chromium.launch({ executablePath: CHROMIUM, headless: true });
    const context = await browser.newContext({ viewport: VIEWPORT, locale: 'id-ID' });
    const page = await context.newPage();
    await page.goto(BASE_URL + '/');
    await page.fill('#pwdUsername', username);
    await page.fill('#password', password);
    await Promise.all([page.waitForURL((url) => url.pathname !== '/'), page.click('form[action="/login"] button[type="submit"]')]);
    await context.storageState({ path: file });
    await browser.close();
    return file;
}
