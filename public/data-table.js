// Tabel daftar yang kolomnya diatur pengguna (komponen x-data-table): kolom yang tampil dan urutannya disimpan di
// browser (localStorage, per tabel). Urutan data, filter, dan pencarian tetap dijalankan server lewat tautan biasa;
// skrip ini hanya mengatur kolom dan membuat panel Filter / Urutkan / Kolom nyaman dipakai. Sel tanpa data-col
// (kotak centang, kolom Aksi) tidak ikut diatur.
//
// Dimuat sekali, tepat sebelum tabel pertama di halaman, supaya pilihan tersimpan sudah berlaku saat tabel digambar:
//   ModulDataTable.prepaint(root)  sebelum isi tabel dibaca: sembunyikan kolom lewat <style data-table-style>;
//   ModulDataTable.arrange(root)   tepat setelah tabel dibaca: susun sel sesuai urutan tersimpan;
//   setelah halaman siap           panel Kolom (tampil/sembunyi, seret untuk mengurutkan), menu di judul kolom,
//                                  halaman di panel Filter, arah di panel Urutkan, dan kotak cari di tiap panel.
(function () {
    if (window.ModulDataTable) return;

    var STORAGE_PREFIX = "modul-table-columns:";

    function each(list, callback) {
        Array.prototype.forEach.call(list, callback);
    }

    function closest(node, selector) {
        var element = node && node.nodeType === 1 ? node : node && node.parentElement;
        return element ? element.closest(selector) : null;
    }

    function keysOf(columns) {
        return columns.map(function (column) {
            return column.key;
        });
    }

    function finePointer() {
        return !window.matchMedia || window.matchMedia("(pointer: fine)").matches;
    }

    // Pengaturan tabel dari atribut root: nama tabel dan kolomnya [{key, label, visible, locked}] (visible = bawaan).
    function settings(root) {
        if (!root.dataTableSettings) {
            var columns = [];
            try {
                columns = JSON.parse(root.getAttribute("data-columns") || "[]");
            } catch (e) {}
            root.dataTableSettings = { name: root.getAttribute("data-table"), columns: columns };
        }
        return root.dataTableSettings;
    }

    function findColumn(table, key) {
        for (var i = 0; i < table.columns.length; i++) {
            if (table.columns[i].key === key) return table.columns[i];
        }
        return null;
    }

    function defaultVisible(table) {
        return keysOf(
            table.columns.filter(function (column) {
                return column.visible;
            })
        );
    }

    // Kolom terkunci (kolom utama) selalu tampil paling depan; kunci yang tidak dikenal atau dobel dibuang.
    function normalize(table, visible) {
        var all = keysOf(table.columns);
        var locked = keysOf(
            table.columns.filter(function (column) {
                return column.locked;
            })
        );
        return locked.concat(
            visible.filter(function (key, index) {
                return all.indexOf(key) !== -1 && locked.indexOf(key) === -1 && visible.indexOf(key) === index;
            })
        );
    }

    function readVisible(table) {
        var saved = null;
        try {
            saved = JSON.parse(window.localStorage.getItem(STORAGE_PREFIX + table.name) || "null");
        } catch (e) {}
        if (!saved || !Array.isArray(saved.visible)) return defaultVisible(table);

        var visible = saved.visible.slice();
        var known = Array.isArray(saved.known) ? saved.known : keysOf(table.columns);
        // Kolom yang ditambahkan setelah pilihan disimpan ikut tampil bila memang tampil secara bawaan.
        table.columns.forEach(function (column) {
            if (column.visible && known.indexOf(column.key) === -1 && visible.indexOf(column.key) === -1) {
                visible.push(column.key);
            }
        });
        return normalize(table, visible);
    }

    function saveVisible(table, visible) {
        try {
            if (visible.join() === defaultVisible(table).join()) {
                window.localStorage.removeItem(STORAGE_PREFIX + table.name);
            } else {
                window.localStorage.setItem(
                    STORAGE_PREFIX + table.name,
                    JSON.stringify({ visible: visible, known: keysOf(table.columns) })
                );
            }
        } catch (e) {}
    }

    // Sama dengan $hiddenCss di resources/views/components/data-table/index.blade.php.
    function hiddenCss(table, visible) {
        var selectors = table.columns
            .filter(function (column) {
                return visible.indexOf(column.key) === -1;
            })
            .map(function (column) {
                return "[data-table=" + table.name + "] table [data-col=" + column.key + "]";
            });
        return selectors.length ? selectors.join(",") + "{display:none!important}" : "";
    }

    // Urutan semua sel: kolom yang tampil sesuai pilihan, lalu yang tersembunyi sesuai urutan bawaan. Kolom yang baru
    // ditampilkan jadi muncul paling kanan.
    function cellOrder(table, visible) {
        return visible.concat(
            keysOf(table.columns).filter(function (key) {
                return visible.indexOf(key) === -1;
            })
        );
    }

    function arrangeCells(root, table, visible) {
        var grid = root.querySelector("table");
        if (!grid || !grid.tHead || !grid.tHead.rows.length) return;

        var current = [];
        each(grid.tHead.rows[0].cells, function (cell) {
            var key = cell.getAttribute("data-col");
            if (key && visible.indexOf(key) !== -1) current.push(key);
        });
        if (current.join() === visible.join()) return;

        var order = cellOrder(table, visible);
        each(grid.rows, function (row) {
            // Sel tanpa data-col tetap di tempatnya: kotak centang di depan, kolom Aksi di ujung. Kolom data disusun
            // sebelum sel tetap pertama yang ada di belakangnya.
            var cells = {};
            var found = false;
            var end = null;
            each(row.cells, function (cell) {
                if (cell.hasAttribute("data-col")) {
                    cells[cell.getAttribute("data-col")] = cell;
                    found = true;
                } else if (found && !end) {
                    end = cell;
                }
            });
            order.forEach(function (key) {
                if (cells[key]) row.insertBefore(cells[key], end);
            });
        });
    }

    function prepaint(root) {
        var table = settings(root);
        var style = root.querySelector("style[data-table-style]");
        if (style) style.textContent = hiddenCss(table, readVisible(table));
    }

    function arrange(root) {
        var table = settings(root);
        arrangeCells(root, table, readVisible(table));
    }

    function enhance(root) {
        if (root.dataTableReady) return;
        root.dataTableReady = true;

        var table = settings(root);
        var visible = readVisible(table);
        var style = root.querySelector("style[data-table-style]");
        var dragging = null;

        function isShown(key) {
            return visible.indexOf(key) !== -1;
        }

        function without(key) {
            return visible.filter(function (other) {
                return other !== key;
            });
        }

        function movable() {
            return visible.filter(function (key) {
                return !findColumn(table, key).locked;
            });
        }

        function update(next) {
            var focused = document.activeElement;
            visible = normalize(table, next);
            saveVisible(table, visible);
            render();
            // Memindahkan elemen di DOM melepas fokusnya. Kembalikan, supaya pengguna keyboard tidak kehilangan posisi.
            if (focused !== document.activeElement && root.contains(focused) && focused.getClientRects().length) {
                focused.focus({ preventScroll: true });
            }
        }

        // Menu di judul kolom tertutup setelah menggeser atau menyembunyikan, jadi fokus pindah ke judul kolomnya.
        function focusHeader(key) {
            var button = key ? root.querySelector('th[data-col="' + key + '"] .dt-th-button') : null;
            if (button && button.getClientRects().length) button.focus({ preventScroll: true });
        }

        // Kolom tampil di kanannya (atau kirinya bila paling kanan), yang mengisi tempatnya saat disembunyikan.
        function neighbourOf(key) {
            var index = visible.indexOf(key);
            return visible[index + 1] || visible[index - 1] || null;
        }

        function render() {
            if (style) style.textContent = hiddenCss(table, visible);
            arrangeCells(root, table, visible);
            renderSections();
            renderHeaderMenus();
            each(root.querySelectorAll("[data-dt-count]"), function (element) {
                element.textContent = visible.length;
            });
            each(root.querySelectorAll("[data-dt-summary]"), function (element) {
                element.textContent = visible.length + " dari " + table.columns.length + " tampil";
            });
        }

        // Panel Kolom dan Urutkan: tiap kolom masuk bagian "tampil" atau "tersembunyi", berurutan seperti di tabel.
        function renderSections() {
            each(root.querySelectorAll("[data-dt-sections]"), function (panel) {
                var lists = {
                    visible: panel.querySelector('[data-dt-section="visible"] [data-dt-list]'),
                    hidden: panel.querySelector('[data-dt-section="hidden"] [data-dt-list]'),
                };
                if (!lists.visible || !lists.hidden) return;

                var items = {};
                each(panel.querySelectorAll("[data-field]"), function (item) {
                    items[item.getAttribute("data-field")] = item;
                });
                cellOrder(table, visible).forEach(function (key) {
                    var item = items[key];
                    if (!item) return;
                    var shown = isShown(key);
                    lists[shown ? "visible" : "hidden"].appendChild(item);
                    item.classList.toggle("is-hidden", !shown);
                    if (item.hasAttribute("data-dt-draggable")) item.draggable = shown;

                    var toggle = item.querySelector('[data-dt-action="toggle"]');
                    if (toggle) {
                        var verb = shown ? "Sembunyikan" : "Tampilkan";
                        toggle.title = verb;
                        toggle.setAttribute("aria-label", verb + " kolom " + findColumn(table, key).label);
                        toggle.querySelector("i").className = "fas " + (shown ? "fa-eye" : "fa-eye-slash");
                    }
                });
                filterItems(panel);
            });
        }

        function renderHeaderMenus() {
            var order = movable();
            each(root.querySelectorAll('th [data-dt-action="left"], th [data-dt-action="right"]'), function (button) {
                var index = order.indexOf(button.getAttribute("data-dt-key"));
                var left = button.getAttribute("data-dt-action") === "left";
                button.disabled = index === -1 || (left ? index === 0 : index === order.length - 1);
            });
        }

        function move(key, step) {
            var order = movable();
            var from = order.indexOf(key);
            var to = from + step;
            if (from === -1 || to < 0 || to >= order.length) return;
            order.splice(from, 1);
            order.splice(to, 0, key);
            update(order);
        }

        // Kotak cari di panel: sembunyikan pilihan yang tidak cocok, juga judul bagian yang jadi kosong.
        function filterItems(scope) {
            var input = scope.querySelector("[data-dt-search]");
            var query = input ? input.value.trim().toLowerCase() : "";
            var found = false;
            each(scope.querySelectorAll("[data-dt-item]"), function (item) {
                var text = (item.getAttribute("data-label") || item.textContent).toLowerCase();
                item.hidden = query !== "" && text.indexOf(query) === -1;
                found = found || !item.hidden;
            });
            each(scope.querySelectorAll("[data-dt-section]"), function (section) {
                section.hidden = !section.querySelector("[data-dt-item]:not([hidden])");
            });
            var empty = scope.querySelector("[data-dt-empty]");
            if (empty) empty.hidden = found || !scope.querySelector("[data-dt-item]");
        }

        function searchScope(input) {
            return closest(input, "[data-dt-page-id]") || closest(input, ".dt-panel");
        }

        // Fokus ke kotak cari bila ada. Di layar sentuh tidak, supaya keyboard tidak muncul sendiri.
        function focusSearch(scope) {
            var input = scope.querySelector("[data-dt-search]");
            if (input && finePointer()) input.focus();
        }

        // Panel Filter: halaman daftar kolom ("fields") dan satu halaman pilihan per kolom.
        function showPage(panel, id, from) {
            var page = null;
            each(panel.querySelectorAll("[data-dt-page-id]"), function (candidate) {
                candidate.hidden = candidate.getAttribute("data-dt-page-id") !== id;
                if (!candidate.hidden) page = candidate;
            });
            if (!page) return;

            var input = page.querySelector("[data-dt-search]");
            if (input) {
                input.value = "";
                filterItems(page);
            }
            fitPanel(panel);
            if (from === undefined) return;
            // Tombol yang diklik ikut tersembunyi, jadi fokus dipindah ke halaman yang baru tampil.
            var target = (finePointer() && input) || (from && page.querySelector('[data-dt-page="' + from + '"]')) || page.querySelector(".dt-panel-back, .dt-field");
            if (target) target.focus();
        }

        // Daftar pilihan di panel dibatasi sisa tinggi layar di bawahnya, supaya bagian bawah panel (mis. "Kembalikan
        // kolom bawaan") tidak keluar layar di laptop. Bila ruangnya cukup, batas dari CSS yang berlaku.
        function fitPanel(panel) {
            each(panel.querySelectorAll(".dt-panel-body"), function (body) {
                body.style.maxHeight = "";
            });
            var page = panel.querySelector("[data-dt-page-id]:not([hidden])") || panel;
            var body = page.querySelector(".dt-panel-body");
            if (!body || !panel.classList.contains("show")) return;

            var box = body.getBoundingClientRect();
            var below = panel.getBoundingClientRect().bottom - box.bottom;
            var room = window.innerHeight - box.top - below - 12;
            var cap = parseFloat(window.getComputedStyle(body).maxHeight) || room;
            body.style.maxHeight = Math.max(160, Math.min(cap, room)) + "px";
        }

        function setDirection(panel, direction) {
            each(panel.querySelectorAll("[data-dt-direction]"), function (button) {
                var on = button.getAttribute("data-dt-direction") === direction;
                button.classList.toggle("active", on);
                button.setAttribute("aria-pressed", on ? "true" : "false");
            });
            each(panel.querySelectorAll("[data-url-" + direction + "]"), function (link) {
                link.setAttribute("href", link.getAttribute("data-url-" + direction));
                link.classList.toggle("is-active", link.hasAttribute("data-active-" + direction));
                var meta = link.querySelector("[data-label-" + direction + "]");
                if (meta) meta.textContent = meta.getAttribute("data-label-" + direction);
            });
        }

        root.addEventListener("click", function (event) {
            var target = event.target;
            var panel = closest(target, ".dt-panel");
            var action = closest(target, "[data-dt-action]");
            var page = closest(target, "[data-dt-page]");
            var direction = closest(target, "[data-dt-direction]");
            var hiddenField = closest(target, '[data-dt-panel="columns"] .dt-field.is-hidden');

            if (action) {
                var key = action.getAttribute("data-dt-key");
                switch (action.getAttribute("data-dt-action")) {
                    case "toggle":
                        update(isShown(key) ? without(key) : visible.concat(key));
                        break;
                    case "hide":
                        var neighbour = neighbourOf(key);
                        update(without(key));
                        focusHeader(neighbour);
                        break;
                    case "left":
                        move(key, -1);
                        focusHeader(key);
                        break;
                    case "right":
                        move(key, 1);
                        focusHeader(key);
                        break;
                    case "reset":
                        update(defaultVisible(table));
                        break;
                    case "search":
                        // Panel ditutup Bootstrap seperti biasa, lalu kursor pindah ke kotak cari tabel.
                        setTimeout(function () {
                            var input = root.querySelector('.data-table-search input[type="search"]');
                            if (input) {
                                input.focus();
                                input.select();
                            }
                        }, 0);
                        return;
                }
            } else if (hiddenField) {
                // Baris kolom yang tersembunyi: klik di mana saja untuk menampilkannya.
                update(visible.concat(hiddenField.getAttribute("data-field")));
            }

            if (page && panel) {
                var current = closest(page, "[data-dt-page-id]");
                showPage(panel, page.getAttribute("data-dt-page"), current ? current.getAttribute("data-dt-page-id") : null);
            }
            if (direction && panel) setDirection(panel, direction.getAttribute("data-dt-direction"));

            // Klik di dalam panel tidak menutupnya, kecuali tautan (yang membuka halaman hasil).
            if (panel && !closest(target, "a[href]")) event.stopPropagation();
        });

        root.addEventListener("input", function (event) {
            if (event.target.matches("[data-dt-search]")) filterItems(searchScope(event.target));
        });

        // Enter di kotak cari membuka pilihan pertama yang cocok (filter atau urutan).
        root.addEventListener("keydown", function (event) {
            if (event.key !== "Enter" || !event.target.matches("[data-dt-search]")) return;
            var first = searchScope(event.target).querySelector("a[data-dt-item]:not([hidden])");
            if (first) {
                event.preventDefault();
                window.location.href = first.href;
            }
        });

        // Seret untuk mengubah urutan kolom di panel Kolom (bagian "Ditampilkan").
        root.addEventListener("dragstart", function (event) {
            var item = closest(event.target, "[data-dt-draggable]");
            if (!item || !item.draggable) return;
            dragging = item;
            item.classList.add("is-dragging");
            event.dataTransfer.effectAllowed = "move";
            try {
                event.dataTransfer.setData("text/plain", item.getAttribute("data-field"));
            } catch (e) {}
        });
        root.addEventListener("dragover", function (event) {
            if (!dragging) return;
            var over = closest(event.target, "[data-field]");
            if (!over || over.parentNode !== dragging.parentNode) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = "move";
            if (over === dragging) return;
            var box = over.getBoundingClientRect();
            // Kolom terkunci tetap paling atas: yang diseret selalu masuk di bawahnya.
            var after = !over.hasAttribute("data-dt-draggable") || event.clientY > box.top + box.height / 2;
            over.parentNode.insertBefore(dragging, after ? over.nextSibling : over);
        });
        root.addEventListener("drop", function (event) {
            if (dragging) event.preventDefault();
        });
        root.addEventListener("dragend", function () {
            if (!dragging) return;
            var list = dragging.parentNode;
            dragging.classList.remove("is-dragging");
            dragging = null;
            var order = [];
            each(list.querySelectorAll("[data-field]"), function (item) {
                order.push(item.getAttribute("data-field"));
            });
            update(order);
        });

        // Bootstrap mengabarkan buka/tutup dropdown lewat event jQuery.
        if (window.jQuery) {
            window
                .jQuery(root)
                .on("shown.bs.dropdown", function (event) {
                    var panel = event.target.querySelector(".dt-panel");
                    if (!panel) return;
                    fitPanel(panel);
                    focusSearch(panel.querySelector("[data-dt-page-id]:not([hidden])") || panel);
                })
                .on("hidden.bs.dropdown", function (event) {
                    var panel = event.target.querySelector(".dt-panel");
                    if (!panel) return;
                    if (panel.querySelector("[data-dt-page-id]")) showPage(panel, "fields");
                    each(panel.querySelectorAll("[data-dt-search]"), function (input) {
                        if (input.value === "") return;
                        input.value = "";
                        filterItems(searchScope(input));
                    });
                });
        }

        window.addEventListener("resize", function () {
            each(root.querySelectorAll(".dt-panel.show"), fitPanel);
        });

        render();
    }

    window.ModulDataTable = { prepaint: prepaint, arrange: arrange, enhance: enhance };

    function enhanceAll() {
        each(document.querySelectorAll("[data-table]"), enhance);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", enhanceAll);
    } else {
        enhanceAll();
    }
})();
