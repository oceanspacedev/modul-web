// Editor Job Description di atas kertas A4 (document-builder/jobdesk-editor.blade.php).
// DOM kertas adalah state-nya: setiap perubahan mengubah DOM lalu layout() menghitung ulang nomor, sel kategori yang
// digabung, huruf bagian, dan jumlah halaman. Semua event didelegasikan ke kertas, jadi kertas hasil Urungkan tetap jalan.
// Saat Simpan, isian form update disusun dari kertas; validasinya tetap di server.
(function () {
    'use strict';

    const form = document.querySelector('[data-jd-editor]');
    if (!form) return;

    const config = JSON.parse(form.querySelector('[data-editor-config]').textContent);
    const paper = form.querySelector('[data-paper]');
    const desk = form.querySelector('[data-desk]');
    const stage = form.querySelector('[data-stage]');
    const toolbar = form.querySelector('.jd-toolbar');
    const bar = form.querySelector('[data-pointbar]');
    const barCategory = bar.querySelector('[data-bar-category]');
    const level = form.querySelector('[data-level]');
    const logoInput = form.querySelector('[data-logo-input]');
    const logoRemove = form.querySelector('[data-logo-remove]');
    const status = form.querySelector('[data-status]');
    const undoButton = form.querySelector('[data-undo]');
    const redoButton = form.querySelector('[data-redo]');
    const duties = config.duties;
    const lists = Object.keys(config.lists);

    let terms = config.terms.slice();
    let logoSrc = config.logo;
    let lastLevel = level.value;
    let zoom = 100;
    let dirty = false;

    // ---------- Bantuan DOM ----------

    // plaintext-only belum didukung semua browser: pakai contenteditable biasa dan tempel sebagai teks polos.
    const plainOnly = (() => { const probe = document.createElement('div'); probe.contentEditable = 'plaintext-only'; return probe.contentEditable === 'plaintext-only'; })();
    const prepare = root => { if (!plainOnly) root.querySelectorAll('[contenteditable]').forEach(el => { el.contentEditable = 'true'; }); };

    const text = el => (el ? el.textContent : '').replace(/\s+/g, ' ').trim();
    const textOf = point => point.querySelector('[data-text]');
    const points = list => [...paper.querySelectorAll('[data-point][data-list="' + list + '"]')];
    const box = list => duties.includes(list) ? paper.querySelector('[data-duties]') : paper.querySelector('[data-points="' + list + '"]');
    const sibling = (point, dir) => {
        const same = points(point.dataset.list);
        return same[same.indexOf(point) + dir] || null;
    };

    function caretTo(el, atStart) {
        el.focus({ preventScroll: true });
        const range = document.createRange();
        range.selectNodeContents(el);
        range.collapse(!!atStart);
        const selection = getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function makePoint(list, value) {
        const template = form.querySelector('template[data-template="' + box(list).dataset.kind + '"]');
        const point = template.content.firstElementChild.cloneNode(true);
        point.dataset.list = list;
        textOf(point).textContent = value;
        prepare(point);
        return point;
    }

    // Taruh poin di akhir daftarnya; kategori tugas yang kosong masuk sebelum baris kategori sesudahnya.
    function place(point) {
        const list = point.dataset.list;
        const same = points(list).filter(p => p !== point);
        if (same.length) return same[same.length - 1].after(point);
        const next = duties.includes(list) ? duties.slice(duties.indexOf(list) + 1).flatMap(points)[0] : null;
        next ? next.before(point) : box(list).appendChild(point);
    }

    // ---------- Istilah asing (miring) ----------

    function termRegex() {
        const unique = new Map();
        terms.map(t => t.trim()).filter(Boolean).forEach(t => { if (!unique.has(t.toLowerCase())) unique.set(t.toLowerCase(), t); });
        const sorted = [...unique.values()].sort((a, b) => b.length - a.length);
        if (!sorted.length) return null;
        const escaped = sorted.map(t => t.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')).join('|');
        return new RegExp(config.termPattern.replace('%s', () => escaped), 'giu');
    }

    function applyTerms(el, regex) {
        const value = el.textContent;
        const parts = regex ? value.split(regex) : [value];
        el.replaceChildren(...parts.map((part, i) => {
            if (i % 2 === 0) return document.createTextNode(part);
            const em = document.createElement('em');
            em.textContent = part;
            return em;
        }).filter(node => node.textContent !== ''));
    }

    function toggleTerm() {
        const selection = getSelection();
        const anchor = selection.anchorNode && (selection.anchorNode.nodeType === 1 ? selection.anchorNode : selection.anchorNode.parentElement);
        if (!anchor || !paper.contains(anchor)) return say(config.messages.select);
        // Kursor di kata yang sudah miring menegakkan seluruh istilahnya.
        const em = anchor.closest('em');
        const word = (em && paper.contains(em) ? em.textContent : selection.toString()).replace(/\s+/g, ' ').trim();
        if (!word) return say(config.messages.select);
        const index = terms.findIndex(t => t.trim().toLowerCase() === word.toLowerCase());
        if (index < 0 && terms.length >= config.limits.items) return say(fill(config.messages.terms, { max: config.limits.items }));

        record();
        index >= 0 ? terms.splice(index, 1) : terms.push(word);
        const regex = termRegex();
        paper.querySelectorAll('[data-terms]').forEach(el => applyTerms(el, regex));
        changed();
    }

    // ---------- Tata letak ----------

    function number(point, n, list) {
        const num = point.querySelector('[data-num]');
        if (num) num.textContent = n + '.';
        textOf(point).setAttribute('aria-label', config.lists[list] + ' ' + n);
    }

    function layout() {
        // Setiap daftar punya minimal satu poin supaya selalu ada tempat menulis.
        lists.forEach(list => { if (!points(list).length) place(makePoint(list, '')); });

        // Tabel tugas: nomor bersambung, sel kategori digabung di baris pertama tiap kategori.
        let n = 0;
        duties.forEach(list => points(list).forEach((row, i, rows) => {
            number(row, ++n, list);
            let cell = row.querySelector('[data-category-cell]');
            if (i > 0) {
                if (cell) cell.remove();
                return;
            }
            if (!cell) {
                cell = document.createElement('td');
                cell.className = 'jd-duty-category';
                cell.dataset.categoryCell = '';
                row.appendChild(cell);
            }
            cell.rowSpan = rows.length;
            cell.textContent = config.lists[list];
        }));
        lists.filter(list => !duties.includes(list)).forEach(list => points(list).forEach((point, i) => number(point, i + 1, list)));

        // Wewenang hanya untuk Leader ke atas; huruf bagian mengikuti bagian yang tampil.
        paper.querySelectorAll('[data-leader-only]').forEach(el => { el.hidden = level.value !== '1'; });
        let letter = 0;
        paper.querySelectorAll('[data-heading]').forEach(heading => {
            if (!heading.closest('[hidden]')) heading.querySelector('[data-letter]').textContent = String.fromCharCode(65 + letter++);
        });

        paper.querySelector('[data-mirror="title"]').textContent = text(paper.querySelector('[data-field="title"]'));
        countPages();
        showBar();
    }

    // Perkiraan halaman: salinan kertas diukur pada lebar A4 (huruf desktop), lalu dipecah per halaman seperti saat
    // dicetak: kop berulang di setiap halaman, judul bagian ikut ke halaman berikutnya bersama isinya, baris satu
    // kategori tugas (sel kategorinya digabung) pindah utuh dengan judul kolom yang berulang, poin tidak terpotong.
    function countPages() {
        const probe = document.createElement('div');
        probe.className = 'jd-probe';
        probe.appendChild(paper.cloneNode(true));
        document.body.appendChild(probe);
        const sheet = probe.firstElementChild;
        const head = sheet.querySelector('.jd-print > thead').offsetHeight;
        const room = config.pageHeight - head;
        const cell = sheet.querySelector('.jd-print > tbody > tr > td');
        const origin = cell.getBoundingClientRect().top;
        const span = (el, extra) => { const r = el.getBoundingClientRect(); return { top: r.top - origin, bottom: r.bottom - origin, ...extra }; };

        const units = [];
        function walk(el) {
            if (el.hidden) return;
            if (el.matches('section')) return [...el.children].forEach(walk);
            if (el.matches('h2')) return units.push(span(el, { keep: true }));
            if (el.matches('.jd-duties')) {
                const repeat = el.tHead.offsetHeight;
                units.push(span(el.tHead, { keep: true }));
                return duties.forEach(list => {
                    const rows = [...el.querySelectorAll('[data-list="' + list + '"]')].map(row => span(row, { repeat }));
                    if (!rows.length) return;
                    const group = { top: rows[0].top, bottom: rows[rows.length - 1].bottom, repeat };
                    group.bottom - group.top + repeat <= room ? units.push(group) : units.push(...rows);
                });
            }
            if (el.matches('.jd-points, .jd-rows')) return el.querySelectorAll(':scope > li, :scope > tbody > tr').forEach(item => units.push(span(item)));
            units.push(span(el));
        }
        [...cell.children].forEach(walk);
        probe.remove();

        let pages = 1;
        let limit = room;
        let shift = 0;
        let start = null;
        units.forEach(unit => {
            if (unit.keep) return start = start || unit;
            const top = start ? start.top : unit.top;
            const repeat = start ? 0 : unit.repeat || 0;
            start = null;
            if (unit.bottom + shift <= limit) return;
            shift = limit + repeat - top;
            for (limit += room, pages++; unit.bottom + shift > limit; limit += room) pages++;
        });
        form.querySelectorAll('[data-page-total]').forEach(el => { el.textContent = pages; });
    }

    let layoutTimer;
    const layoutSoon = () => { clearTimeout(layoutTimer); layoutTimer = setTimeout(layout, 250); };

    // ---------- Urungkan / Ulangi ----------

    const undo = [];
    const redo = [];
    let typingIn = null;
    let typingAt = 0;
    const snapshot = () => ({ html: paper.innerHTML, level: level.value, terms: terms.slice() });

    function push(state) {
        undo.push(state);
        if (undo.length > 100) undo.shift();
        redo.length = 0;
        typingIn = null;
    }
    const record = () => push(snapshot());

    function restore(state) {
        paper.innerHTML = state.html;
        level.value = lastLevel = state.level;
        terms = state.terms.slice();
        renderLogo();
        hovered = null;
        layout();
        changed();
    }

    function step(from, to) {
        if (!from.length) return;
        to.push(snapshot());
        restore(from.pop());
    }

    // ---------- Status simpan ----------

    function changed() {
        dirty = true;
        saveError(null);
        status.textContent = config.messages.unsaved;
        undoButton.disabled = !undo.length;
        redoButton.disabled = !redo.length;
    }

    let sayTimer;
    function say(message) {
        status.textContent = message;
        clearTimeout(sayTimer);
        sayTimer = setTimeout(() => { status.textContent = dirty ? config.messages.unsaved : ''; }, 4000);
    }

    function fieldError(name, message) {
        const slot = paper.querySelector('[data-error-for="' + name + '"]');
        const el = paper.querySelector('[data-field="' + name + '"]');
        slot.textContent = message || '';
        slot.hidden = !message;
        message ? el.setAttribute('aria-invalid', 'true') : el.removeAttribute('aria-invalid');
    }

    // ---------- Batas isi ----------

    const fill = (message, values) => message.replace(/:(\w+)/g, (all, key) => typeof values[key] === 'number' ? values[key].toLocaleString('id-ID') : values[key]);

    // Server memotong teks yang melewati batas, jadi kelebihannya ditolak di sini supaya tidak hilang diam-diam.
    function overLimit() {
        const { items, point: pointMax, text: textMax } = config.limits;
        for (const list of lists) {
            const extra = points(list)[items];
            if (extra) return { el: textOf(extra), message: fill(config.messages.many, { name: config.lists[list], count: points(list).length, max: items }) };
        }
        for (const el of paper.querySelectorAll('[data-text], [data-field^="content"]')) {
            const max = el.matches('[data-text]') ? pointMax : textMax;
            const count = [...text(el)].length;
            if (count > max) return { el, message: fill(config.messages.long, { name: el.getAttribute('aria-label'), count, max }) };
        }
        return null;
    }

    function saveError(problem) {
        paper.querySelectorAll('[data-over-limit]').forEach(el => { el.removeAttribute('data-over-limit'); el.removeAttribute('aria-invalid'); });
        const box = form.querySelector('[data-save-error]');
        box.hidden = !problem;
        box.textContent = problem ? problem.message : '';
        if (!problem) return;
        problem.el.setAttribute('data-over-limit', '');
        problem.el.setAttribute('aria-invalid', 'true');
    }

    // ---------- Logo ----------

    function renderLogo() {
        const img = paper.querySelector('[data-logo-img]');
        if (logoSrc) img.src = logoSrc;
        img.hidden = !logoSrc;
        paper.querySelector('[data-logo-empty]').hidden = !!logoSrc;
        paper.querySelector('[data-logo-clear]').hidden = !logoSrc;
    }

    logoInput.addEventListener('change', () => {
        if (!logoInput.files.length) return;
        logoSrc = URL.createObjectURL(logoInput.files[0]);
        logoRemove.value = '0';
        renderLogo();
        changed();
    });

    // ---------- Toolbar poin ----------

    let hovered = null;
    let target = null;
    let hoverTimer;

    function currentPoint() {
        if (hovered && hovered.isConnected) return hovered;
        const active = document.activeElement;
        if (bar.contains(active)) return target && target.isConnected ? target : null;
        return active && paper.contains(active) ? active.closest('[data-point]') : null;
    }

    function showBar() {
        target = currentPoint();
        if (!target) {
            bar.hidden = true;
            return;
        }
        const list = target.dataset.list;
        const leader = level.value === '1';
        barCategory.hidden = !(duties.includes(list) || list === 'authority');
        barCategory.querySelectorAll('[data-leader-only]').forEach(option => { option.disabled = option.hidden = !leader; });
        barCategory.value = list;
        bar.querySelector('[data-action="up"]').disabled = !sibling(target, -1);
        bar.querySelector('[data-action="down"]').disabled = !sibling(target, 1);
        bar.hidden = false;

        // Di samping teksnya bila muat. Bila tidak, di atas poinnya (menutupi poin sebelumnya, bukan teks poin ini), atau
        // di bawahnya bila tertutup toolbar atas.
        const rect = target.getBoundingClientRect();
        const deskRect = desk.getBoundingClientRect();
        const beside = textOf(target).getBoundingClientRect().right - deskRect.left;
        if (beside + bar.offsetWidth <= deskRect.width) {
            bar.style.transform = 'translate(' + Math.ceil(beside) + 'px,' + Math.round(rect.top - deskRect.top) + 'px)';
            return;
        }
        const room = rect.top - bar.offsetHeight - 4 >= toolbar.getBoundingClientRect().bottom;
        const top = room ? rect.top - deskRect.top - bar.offsetHeight - 2 : rect.bottom - deskRect.top + 2;
        const left = Math.max(0, Math.min(rect.right - deskRect.left - bar.offsetWidth, deskRect.width - bar.offsetWidth));
        bar.style.transform = 'translate(' + Math.round(left) + 'px,' + Math.round(top) + 'px)';
    }

    // Pindah ke poin lain lewat hover diberi jeda, supaya toolbar tidak melompat saat penunjuk menuju ke sana.
    function hoverTo(point) {
        clearTimeout(hoverTimer);
        if (point === hovered) return;
        hoverTimer = setTimeout(() => { hovered = point; showBar(); }, point && hovered ? 200 : point ? 0 : 300);
    }

    // Hanya gerakan penunjuk yang sungguhan: poin yang bergeser ke bawah penunjuk diam (setelah Tambah, Hapus, atau
    // toolbar pindah) tidak merebut toolbar dari poin yang sedang ditulis.
    paper.addEventListener('pointermove', event => {
        // Sel kategori milik semua poin di kategorinya, jadi tidak memindahkan toolbar ke poin pertamanya.
        if (event.target.closest('[data-category-cell]')) return;
        if (event.pointerType === 'mouse' && (event.movementX || event.movementY)) hoverTo(event.target.closest('[data-point]'));
    });
    paper.addEventListener('pointerleave', event => { if (event.pointerType === 'mouse') hoverTo(null); });
    bar.addEventListener('pointerenter', () => clearTimeout(hoverTimer));
    bar.addEventListener('pointerleave', event => { if (event.pointerType === 'mouse') hoverTo(null); });
    // Tombol tidak mengambil fokus, jadi kursor tetap di poin yang sedang ditulis.
    bar.addEventListener('pointerdown', event => { if (event.target.closest('button')) event.preventDefault(); });

    function act(action, point, byKeyboard) {
        record();
        const list = point.dataset.list;
        let focus = point;
        if (action === 'up') sibling(point, -1).before(point);
        if (action === 'down') sibling(point, 1).after(point);
        if (action === 'add') {
            // Toolbar pindah ke poin baru yang sedang ditulis, bukan poin di bawah penunjuk.
            focus = makePoint(list, '');
            point.after(focus);
            hovered = null;
        }
        if (action === 'remove') {
            focus = sibling(point, -1) || sibling(point, 1);
            point.remove();
            hovered = null;
        }
        layout();
        changed();
        if (action === 'remove') {
            say(config.messages.removed);
            // Toolbar tidak pindah ke poin sebelahnya, supaya klik atau ketukan kedua tidak menghapus poin lain.
            if (!byKeyboard) {
                if (paper.contains(document.activeElement)) document.activeElement.blur();
                bar.hidden = true;
                return;
            }
        }
        if (focus) caretTo(textOf(focus), action === 'add');
    }

    bar.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (button && target) act(button.dataset.action, target, event.detail === 0);
    });

    // Pindah kategori: baris tabel tetap baris tabel; antara tabel tugas dan Wewenang poinnya dibuat ulang.
    function move(point, list) {
        let moved = point;
        if (duties.includes(list) && duties.includes(point.dataset.list)) {
            const cell = point.querySelector('[data-category-cell]');
            if (cell) cell.remove();
            point.dataset.list = list;
        } else {
            moved = makePoint(list, textOf(point).textContent);
            point.remove();
            applyTerms(textOf(moved), termRegex());
        }
        points(list).filter(p => p !== moved && !text(textOf(p))).forEach(p => p.remove());
        place(moved);
        return moved;
    }

    barCategory.addEventListener('change', () => {
        if (!target) return;
        record();
        const moved = move(target, barCategory.value);
        hovered = null;
        layout();
        changed();
        caretTo(textOf(moved));
    });

    // Tab dari poin masuk ke toolbar poinnya, Tab dari tombol terakhir lanjut ke isian berikutnya.
    function editables() { return [...paper.querySelectorAll('[contenteditable]')].filter(el => !el.closest('[hidden]')); }
    bar.addEventListener('keydown', event => {
        const controls = [...bar.querySelectorAll('select, button')].filter(el => !el.disabled && !el.hidden);
        const at = controls.indexOf(document.activeElement);
        if (event.key === 'Escape' || (event.key === 'Tab' && event.shiftKey && at === 0)) {
            event.preventDefault();
            caretTo(textOf(target));
        } else if (event.key === 'Tab' && !event.shiftKey && at === controls.length - 1) {
            event.preventDefault();
            const all = editables();
            const next = all[all.indexOf(textOf(target)) + 1];
            hovered = null;
            next ? caretTo(next, true) : caretTo(textOf(target));
        }
    });

    // ---------- Menyunting di kertas ----------

    // Hapus teks yang diblok, lalu ambil teks sesudah kursor dari isian itu.
    function cutAfterCaret(el) {
        const selection = getSelection();
        if (!selection.rangeCount || !el.contains(selection.anchorNode)) return '';
        const range = selection.getRangeAt(0);
        range.deleteContents();
        const tail = document.createRange();
        tail.setStart(range.endContainer, range.endOffset);
        tail.setEnd(el, el.childNodes.length);
        return tail.extractContents().textContent.trim();
    }

    paper.addEventListener('keydown', event => {
        const el = event.target.closest('[contenteditable]');
        if (!el || event.isComposing) return;
        const point = el.matches('[data-text]') ? el.closest('[data-point]') : null;

        if (event.key === 'Enter') {
            event.preventDefault();
            if (!point) return;
            // Enter = poin baru di bawahnya; teks sesudah kursor ikut pindah.
            record();
            const added = makePoint(point.dataset.list, cutAfterCaret(el));
            point.after(added);
            applyTerms(textOf(added), termRegex());
            hovered = null;
            layout();
            changed();
            caretTo(textOf(added), true);
        } else if (event.key === 'Backspace' && point && el.textContent === '') {
            // Backspace di poin kosong menghapusnya dan kursor naik ke poin sebelumnya.
            const up = sibling(point, -1);
            const other = up || sibling(point, 1);
            if (!other) return;
            event.preventDefault();
            record();
            point.remove();
            hovered = null;
            layout();
            changed();
            caretTo(textOf(other), !up);
        } else if (event.key === 'Tab' && !event.shiftKey && point && !bar.hidden && target === point) {
            event.preventDefault();
            const first = [...bar.querySelectorAll('select, button')].find(c => !c.disabled && !c.hidden);
            if (first) first.focus();
        }
    });

    paper.addEventListener('beforeinput', event => {
        if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') {
            event.preventDefault();
            event.inputType === 'historyUndo' ? step(undo, redo) : step(redo, undo);
            return;
        }
        if (event.inputType === 'insertParagraph' || event.inputType === 'insertLineBreak') {
            event.preventDefault();
            return;
        }
        // Ketikan beruntun di satu isian jadi satu langkah urungkan.
        const el = event.target.closest('[contenteditable]');
        const now = Date.now();
        if (el !== typingIn || now - typingAt > 1500) {
            push(snapshot());
            typingIn = el;
        }
        typingAt = now;
    });

    paper.addEventListener('input', event => {
        const el = event.target.closest('[contenteditable]');
        if (!el) return;
        // Sisa <br> membuat isian kosong tidak lagi :empty (teks contoh hilang).
        if (el.textContent === '' && el.firstChild) el.replaceChildren();
        if (el.matches('[data-field="title"]')) paper.querySelector('[data-mirror="title"]').textContent = text(el);
        if (el.matches('[data-field="effective_date"]')) fieldError('effective_date', '');
        changed();
        layoutSoon();
    });

    // Beberapa baris yang ditempel di sebuah poin jadi satu poin per baris; di isian lain disambung jadi satu baris.
    paper.addEventListener('paste', event => {
        const el = event.target.closest('[contenteditable]');
        if (!el) return;
        const lines = event.clipboardData.getData('text/plain').split(/\r?\n/)
            .map(line => line.replace(/^\s*(?:[-•●▪*]|\d+[.)])\s+/, '').replace(/\s+/g, ' ').trim()).filter(Boolean);
        if (lines.length < 2 && plainOnly) return;
        event.preventDefault();
        const point = el.closest('[data-point]');
        record();
        if (lines.length < 2 || !point) {
            document.execCommand('insertText', false, lines.length ? lines.join(' ') : '');
            return;
        }
        const rest = cutAfterCaret(el);
        el.textContent = (el.textContent.trim() + ' ' + lines.shift()).trim();
        applyTerms(el, termRegex());
        let last = point;
        lines.forEach(line => {
            const added = makePoint(point.dataset.list, line);
            applyTerms(textOf(added), termRegex());
            last.after(added);
            last = added;
        });
        if (rest) textOf(last).append(' ' + rest);
        hovered = null;
        layout();
        changed();
        caretTo(textOf(last));
    });

    paper.addEventListener('focusin', () => showBar());
    paper.addEventListener('focusout', event => {
        const el = event.target.closest && event.target.closest('[data-terms]');
        if (el) applyTerms(el, termRegex());
        setTimeout(showBar);
    });
    bar.addEventListener('focusout', () => setTimeout(showBar));

    paper.addEventListener('click', event => {
        if (event.target.closest('[data-logo-pick]')) logoInput.click();
        if (event.target.closest('[data-logo-clear]')) {
            logoInput.value = '';
            logoSrc = null;
            logoRemove.value = '1';
            renderLogo();
            changed();
        }
    });

    // ---------- Toolbar atas ----------

    undoButton.addEventListener('click', () => step(undo, redo));
    redoButton.addEventListener('click', () => step(redo, undo));
    form.querySelector('[data-italic]').addEventListener('pointerdown', event => event.preventDefault());
    form.querySelector('[data-italic]').addEventListener('click', toggleTerm);
    form.querySelector('[data-print]').addEventListener('click', () => window.print());
    // Browser memakai judul halaman sebagai nama file PDF.
    const pageTitle = document.title;
    window.addEventListener('beforeprint', () => { document.title = config.fileName; });
    window.addEventListener('afterprint', () => { document.title = pageTitle; });

    level.addEventListener('change', () => {
        push({ ...snapshot(), level: lastLevel });
        lastLevel = level.value;
        layout();
        changed();
        const authority = points('authority');
        if (level.value === '1' && authority.every(p => !text(textOf(p)))) {
            textOf(authority[0]).scrollIntoView({ block: 'center' });
            caretTo(textOf(authority[0]));
            say(config.messages.authority);
        }
    });

    form.querySelectorAll('[data-zoom]').forEach(button => button.addEventListener('click', () => {
        zoom = Math.min(120, Math.max(70, zoom + Number(button.dataset.zoom)));
        stage.style.setProperty('--jd-zoom', zoom / 100);
        form.querySelector('[data-zoom-value]').textContent = zoom + '%';
        showBar();
    }));

    document.addEventListener('keydown', event => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.target.matches('input, textarea, select')) return;
        const key = event.key.toLowerCase();
        if (key === 'z' && !event.shiftKey) step(undo, redo);
        else if (key === 'y' || (key === 'z' && event.shiftKey)) step(redo, undo);
        else return;
        event.preventDefault();
    });

    // ---------- Simpan ----------

    // dd/mm/yyyy -> yyyy-mm-dd; '' tetap kosong; null bila bukan tanggal.
    function isoDate(value) {
        if (value === '') return '';
        const match = value.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (!match) return null;
        const [day, month, year] = [Number(match[1]), Number(match[2]), Number(match[3])];
        const date = new Date(year, month - 1, day);
        if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return null;
        return year + '-' + String(month).padStart(2, '0') + '-' + String(day).padStart(2, '0');
    }

    form.addEventListener('submit', event => {
        const title = paper.querySelector('[data-field="title"]');
        const date = paper.querySelector('[data-field="effective_date"]');
        const iso = isoDate(text(date));
        fieldError('title', text(title) ? '' : config.messages.title);
        fieldError('effective_date', iso !== null ? '' : /^\d{1,2}\/\d{1,2}\/\d{4}$/.test(text(date)) ? config.messages.noDate : config.messages.date);
        const problem = overLimit();
        saveError(problem);
        const invalid = !text(title) ? title : iso === null ? date : problem ? problem.el : null;
        if (invalid) {
            event.preventDefault();
            caretTo(invalid);
            invalid.scrollIntoView({ block: 'center' });
            return;
        }

        form.querySelectorAll('[data-payload]').forEach(input => input.remove());
        const add = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            input.dataset.payload = '';
            form.appendChild(input);
        };
        paper.querySelectorAll('[data-field]').forEach(el => add(el.dataset.field, el === date ? iso : text(el)));
        paper.querySelectorAll('[data-point]').forEach(point => add('content[' + point.dataset.list + '][]', text(textOf(point))));
        terms.forEach(term => add('content[foreign_terms][]', term));
        dirty = false;

        // Word: halaman tetap di editor dan file terunduh, jadi logo yang sudah terkirim tidak perlu dikirim lagi.
        if (event.submitter && event.submitter.value === 'word') {
            say(config.messages.word);
            setTimeout(() => { logoInput.value = ''; });
        }
    });

    window.addEventListener('beforeunload', event => {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    prepare(paper);
    layout();
    if (config.unsaved) changed();
    if (document.fonts) document.fonts.ready.then(layout);
    window.addEventListener('resize', layoutSoon);
})();
