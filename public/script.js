// Semua dropdown (<select>) bisa diketik untuk mencari (Select2), termasuk
// yang ditambahkan lewat JS belakangan. Untuk tetap memakai dropdown bawaan
// browser, beri <select> (atau pembungkusnya) atribut data-native-select.
// Di dalam modal Bootstrap, daftar pilihannya ditempel ke modal itu supaya
// kolom pencariannya tetap bisa diketik (focus trap modal).
var SEARCHABLE_SELECT = "select";
var NATIVE_SELECT_AREA = "[data-native-select], .phpdebugbar";

window.initSearchableSelects = function (scope) {
    if (!$.fn.select2) {
        return;
    }
    var selects = $(scope || document)
        .find(SEARCHABLE_SELECT)
        .addBack(SEARCHABLE_SELECT)
        .filter(function () {
            // Yang sudah dipasang (mis. oleh skrip halaman) tidak diulang.
            return !$(this).hasClass("select2-hidden-accessible") && !$(this).closest(NATIVE_SELECT_AREA).length;
        })
        .get();
    var batch = 50;

    function init(select) {
        var $select = $(select);
        if ($select.hasClass("select2-hidden-accessible") || !document.body.contains(select)) {
            return;
        }
        var $modal = $select.closest(".modal");
        var options = {
            width: select.style.width || "100%",
            dropdownParent: $modal.length ? $modal : $(document.body),
        };
        // Pilihan ganda mencari lewat kotaknya sendiri; tanpa placeholder kotak
        // itu terlihat seperti isian kosong. (Atur sendiri lewat data-placeholder.)
        if (select.multiple && !$select.data("placeholder")) {
            options.placeholder = "Ketik untuk mencari...";
        }
        $select.select2(options);
    }

    // Batch pertama langsung, sisanya bertahap supaya halaman dengan
    // ratusan dropdown (mis. satu per baris tabel) tidak macet saat dibuka.
    (function next(start) {
        selects.slice(start, start + batch).forEach(init);
        if (start + batch < selects.length) {
            setTimeout(function () {
                next(start + batch);
            }, 0);
        }
    })(0);
};

// Select2 4.0.13 + jQuery 3.6 tidak memindahkan kursor ke kolom pencarian
// saat dropdown dibuka, jadi user harus klik dulu sebelum bisa mengetik.
$(document).on("select2:open", function (e) {
    var select2 = $(e.target).data("select2");
    var field = select2 && select2.dropdown && select2.dropdown.$search;
    if (field && field.length) {
        setTimeout(function () {
            field[0].focus();
        }, 0);
    }
});

// Select2 mengabarkan perubahan pilihan lewat jQuery .trigger("change"), yang
// tidak sampai ke listener addEventListener("change") biasa. Untuk dropdown
// Select2, kirim event change native: listener jQuery, native, dan atribut
// onchange semuanya tetap jalan, masing-masing sekali.
$.event.special.change = $.extend({}, $.event.special.change, {
    trigger: function (event) {
        if (
            this.nodeName === "SELECT" &&
            $(this).hasClass("select2-hidden-accessible") &&
            !event.namespace &&
            arguments.length === 1
        ) {
            this.dispatchEvent(new Event("change", { bubbles: true }));
            return false;
        }
    },
});

$(document).ready(function () {
    initSearchableSelects();

    // Dropdown yang muncul belakangan (baris tabel, form dari JS) ikut dipasang.
    if (window.MutationObserver) {
        new MutationObserver(function (mutations) {
            var added = [];
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1 && (node.nodeName === "SELECT" || node.querySelector("select"))) {
                        added.push(node);
                    }
                });
            });
            if (added.length) {
                initSearchableSelects(added);
            }
        }).observe(document.body, { childList: true, subtree: true });
    }
    $(".viewoption").click(function (e) {
        var $option = $("#options");
        $option.empty();
        var $id = $(this).data("id");
        $.ajax({
            type: "GET",
            url: "/option/get?id=" + $id,
            success: function (data) {
                $("#modalOptionLabel").empty();
                if (data && data.length > 0) {
                    $("#modalOptionLabel").append(data[0].question.question);
                    $.each(data, function (index, value) {
                        $option.append(
                            '<div id="option' +
                                index +
                                '" class="col-12 d-flex justify-content-between"><p>' +
                                value.content +
                                "</p></div>"
                        );
                        if (value.is_true) {
                            $("#option" + index).append(
                                '<div><button class="btn far fa-check-circle" style="color: green;"></button></div>'
                            );
                        }
                    });
                }
            },
        });
        $("#modalOption").modal("show");
    });

    $("#modalClose").click(function (e) {
        $("#modalOption").modal("hide");
    });

    if ($.fn.daterangepicker) {
        $("#tanggal").daterangepicker();

        $("#tanggalExport").daterangepicker({
            parentEl: "#exportAbsent .modal-body",
        });

        $("#tanggalChart").daterangepicker();
    }

    if ($.fn.datepicker) {
        $("#bulanChart").datepicker({
            format: "yyyy-mm",
            startView: "months",
            minViewMode: "months",
        });
    }
});


// Badge notifikasi (lonceng topbar & menu sidebar) diperbarui tiap menit, supaya hasil import/export yang
// selesai di belakang layar langsung terlihat tanpa memuat ulang halaman.
$(function () {
    var $badges = $("[data-notification-count]");
    if (!$badges.length) {
        return;
    }

    function refresh() {
        if (document.hidden) {
            return;
        }
        $.getJSON("/notifikasi/unread-count").done(function (data) {
            var count = data.count || 0;
            $badges.text(count > 99 ? "99+" : count).prop("hidden", count === 0);
        });
    }

    setInterval(refresh, 60000);
    document.addEventListener("visibilitychange", refresh);
});


// Topbar sticky border saat halaman digulir.
$(function () {
    var $header = $(".main-header");
    if (!$header.length) {
        return;
    }

    function syncScrolled() {
        $header.toggleClass("is-scrolled", window.scrollY > 4);
    }

    syncScrolled();
    window.addEventListener("scroll", syncScrolled, { passive: true });
});


// Sidebar ciut (layar >= 992px): sidebar tidak melebar saat di-hover (lihat app.css). Nama menu yang di-hover
// atau difokus tampil di samping ikonnya, lengkap dengan submenunya kalau ada, supaya submenu tetap bisa dibuka.
// Di layar < 992px sidebar berperan sebagai drawer geser (sinkron memakai matchMedia agar tidak terpengaruh
// lebar scrollbar di sekitar 992px). Pilihan ciut/lebar diingat untuk halaman berikutnya (header.blade.php).
$(function () {
    var $sidebar = $(".main-sidebar");
    if (!$sidebar.length) {
        return;
    }

    var wide = window.matchMedia("(min-width: 992px)");
    var $flyout = $('<div class="sidebar-flyout" role="tooltip" hidden></div>').appendTo("body");
    var hideTimer = null;
    var current = null;
    var openedAt = 0;

    function isCollapsed() {
        return wide.matches && $("body").hasClass("sidebar-collapse");
    }

    function hide(delay) {
        clearTimeout(hideTimer);
        var run = function () {
            $flyout.prop("hidden", true);
            current = null;
            openedAt = 0;
        };
        if (delay) {
            hideTimer = setTimeout(run, delay);
        } else {
            run();
        }
    }

    function show(link) {
        clearTimeout(hideTimer);
        if (!isCollapsed()) {
            return hide();
        }
        if (current === link && !$flyout.prop("hidden")) {
            return;
        }
        current = link;
        openedAt = Date.now();

        // Nama menu tanpa panah submenu dan badge di dalam <p>; badge notifikasi dipindah ke judul flyout bila aktif.
        var $label = $(link).children("p").clone();
        $label.find(".right").remove();
        var $badge = $(link).find("[data-notification-count]").first();
        var $title = $('<div class="sidebar-flyout-title"></div>').text($.trim($label.text()));
        if ($badge.length && !$badge.prop("hidden")) {
            $title.append(" ").append($('<span class="badge badge-primary ml-2"></span>').text($.trim($badge.text())));
        }
        $flyout.empty().append($title);

        var $children = $(link).parent().children(".nav-treeview").find("> .nav-item > .nav-link");
        $flyout.toggleClass("has-menu", $children.length > 0);
        if ($children.length) {
            var $menu = $('<div class="sidebar-flyout-menu"></div>').appendTo($flyout);
            $children.each(function () {
                var $item = $('<a class="sidebar-flyout-link"></a>')
                    .attr("href", this.getAttribute("href"))
                    .toggleClass("active", $(this).hasClass("active"))
                    .text($.trim($(this).text()));
                if (this.hasAttribute("target")) {
                    $item.attr("target", this.getAttribute("target"));
                }
                if (this.hasAttribute("rel")) {
                    $item.attr("rel", this.getAttribute("rel"));
                }
                $item.appendTo($menu);
            });
        }

        // Baris judul sejajar dengan baris menu yang di-hover, tetap di dalam layar.
        var rect = link.getBoundingClientRect();
        $flyout.prop("hidden", false).css({ left: $sidebar[0].getBoundingClientRect().right + 8, top: 0 });
        var top = Math.min(rect.top, window.innerHeight - $flyout.outerHeight() - 8);
        $flyout.css("top", Math.max(8, top));
    }

    function syncViewport() {
        hide();
        var $body = $("body");
        if (wide.matches) {
            var rememberCollapsed = false;
            try {
                rememberCollapsed = localStorage.getItem("sidebar-collapsed") === "1";
            } catch (err) {}
            $body.removeClass("sidebar-open sidebar-closed").toggleClass("sidebar-collapse", rememberCollapsed);
        } else {
            $body.removeClass("sidebar-open").addClass("sidebar-closed sidebar-collapse");
        }
    }

    $sidebar
        .on("mouseenter focusin", ".nav-sidebar > .nav-item > .nav-link", function () {
            show(this);
        })
        .on("mouseleave focusout", ".nav-sidebar > .nav-item > .nav-link", function () {
            hide(150);
        })
        .on("click", ".nav-sidebar > .nav-item > .nav-link", function (e) {
            if (!isCollapsed()) {
                return;
            }
            if ($(this).parent().children(".nav-treeview").length) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (current === this && !$flyout.prop("hidden")) {
                    if (Date.now() - openedAt > 400) {
                        hide();
                    }
                } else {
                    show(this);
                }
            }
        });

    // Jeda 150ms di atas memberi waktu kursor pindah dari ikon ke submenu di flyout.
    $flyout
        .on("mouseenter focusin", function () {
            clearTimeout(hideTimer);
        })
        .on("mouseleave focusout", function () {
            hide(150);
        });

    document.addEventListener("pointerdown", function (e) {
        if (!$flyout.prop("hidden") && e.target && e.target.closest && !e.target.closest(".main-sidebar, .sidebar-flyout")) {
            hide();
        }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key !== "Escape") {
            return;
        }
        hide();
        if (!wide.matches && $("body").hasClass("sidebar-open")) {
            var $toggle = $('[data-widget="pushmenu"]').first();
            if ($toggle.length && $.fn.PushMenu) {
                $toggle.PushMenu("collapse");
            } else {
                $("body").removeClass("sidebar-open").addClass("sidebar-closed sidebar-collapse");
            }
        }
    });

    $sidebar[0].addEventListener("scroll", function () {
        hide();
    }, true);
    $(window).on("resize", function () {
        hide();
    });

    if (wide.addEventListener) {
        wide.addEventListener("change", syncViewport);
    } else if (wide.addListener) {
        wide.addListener(syncViewport);
    }

    $(document).on("collapsed.lte.pushmenu shown.lte.pushmenu", function (e) {
        hide();
        var $body = $("body");
        if (!wide.matches) {
            if (e.type === "shown") {
                $body.addClass("sidebar-open").removeClass("sidebar-closed sidebar-collapse");
            } else {
                $body.removeClass("sidebar-open").addClass("sidebar-closed sidebar-collapse");
            }
            return;
        }
        $body.removeClass("sidebar-open sidebar-closed");
        try {
            localStorage.setItem("sidebar-collapsed", e.type === "collapsed" ? "1" : "0");
        } catch (err) {}
    });
});

// Modal form yang gagal validasi dibuka lagi saat halaman dimuat, supaya isian
// dan pesan error-nya langsung terlihat (beri atribut data-show-on-load).
$(function () {
    $(".modal[data-show-on-load]").first().modal("show");
});

// Panel tambah/edit (x-record-panel): satu form di halaman daftar untuk menambah dan mengedit data.
// [data-record-add="#panel"] mengosongkan form; [data-record-edit="#panel"] mengisinya dari data-record (JSON yang
// kuncinya sama dengan atribut name kolom form) dan mengarahkan form ke alamat update data itu.
$(document).on("click", "[data-record-add], [data-record-edit]", function (e) {
    e.preventDefault();

    var editing = this.hasAttribute("data-record-edit");
    var $panel = $(this.getAttribute(editing ? "data-record-edit" : "data-record-add"));
    var $form = $panel.closest("form[data-record-form]");
    var record = editing ? $(this).data("record") : null;
    if (!$form.length || (editing && !record)) {
        return;
    }

    $form.attr("action", editing ? String($form.data("updateUrl")).replace("__ID__", record.id) : $form.data("storeUrl"));
    $form.find('input[name="_method"]').prop("disabled", !editing);
    $form.find('input[name="_record_id"]').val(editing ? record.id : "");
    $form.find("[data-record-title]").text((editing ? "Edit " : "Tambah ") + $form.data("noun"));
    $form.find("[data-record-submit]").text(editing ? "Simpan Perubahan" : "Simpan");

    // Pesan error dari percobaan sebelumnya tidak berlaku untuk data yang baru dibuka.
    $form.find(".is-invalid").removeClass("is-invalid");
    $form.find(".invalid-feedback").remove();
    $form.find("[name]").not('[type="hidden"]').each(function () {
        var value = record ? record[this.name] : "";
        $(this).val(value === null || value === undefined ? "" : String(value));
        // Pilihan tanpa opsi kosong (mis. Status) kembali ke opsi pertamanya.
        if (this.tagName === "SELECT" && this.selectedIndex < 0) {
            this.selectedIndex = 0;
        }
        $(this).trigger("change");
    });

    $panel.modal("show");
});

$(document).on("shown.bs.modal", "form[data-record-form] .modal", function () {
    $(this).find("input:visible, textarea:visible").not('[type="hidden"]').first().trigger("focus");
});

// Konfirmasi bergaya aplikasi untuk aksi yang perlu dicek dulu (hapus, arsipkan, kirim ulang, ...).
// Pakai atribut data-confirm="Pesan?" pada <form> atau pada tombol submit-nya. Tombol "OK" memakai teks tombol yang
// diklik (mis. "Arsipkan"), dan berwarna merah untuk form DELETE atau tombol .text-danger.
// Bisa juga dipanggil dari skrip: window.confirmAction("Pesan?", function () { ... }, { ok: "Hapus", danger: true }).
(function () {
    var onConfirm = null;
    var $dialog = null;

    function dialog() {
        if ($dialog) {
            return $dialog;
        }
        $dialog = $(
            '<div class="modal fade modal-center" id="confirmDialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="confirmDialogText">' +
                '<div class="modal-dialog modal-dialog-centered modal-sm" role="document">' +
                    '<div class="modal-content">' +
                        '<div class="modal-body"><p class="mb-0 text-break" id="confirmDialogText" style="white-space: pre-line;"></p></div>' +
                        '<div class="modal-footer">' +
                            '<button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>' +
                            '<button type="button" class="btn" data-confirm-ok></button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>'
        ).appendTo("body");
        $dialog.on("click", "[data-confirm-ok]", function () {
            var run = onConfirm;
            onConfirm = null;
            $dialog.modal("hide");
            if (run) {
                run();
            }
        });
        $dialog.on("shown.bs.modal", function () {
            $dialog.find("[data-confirm-ok]").trigger("focus");
        });
        $dialog.on("hidden.bs.modal", function () {
            onConfirm = null;
        });
        return $dialog;
    }

    window.confirmAction = function (message, run, options) {
        options = options || {};
        var $d = dialog();
        $d.find("#confirmDialogText").text(message);
        $d.find("[data-confirm-ok]")
            .text(options.ok || "Lanjutkan")
            .toggleClass("btn-danger", !!options.danger)
            .toggleClass("btn-primary", !options.danger);
        onConfirm = run;
        $d.modal("show");
    };

    function okLabel(button) {
        var text = button ? $.trim(button.value && button.tagName === "INPUT" ? button.value : button.textContent) : "";
        return text && text.length <= 30 ? text : "Lanjutkan";
    }

    function isDanger(form, button) {
        return !!(
            (form && form.querySelector('input[name="_method"][value="DELETE"]')) ||
            (button && (button.classList.contains("text-danger") || button.classList.contains("btn-danger")))
        );
    }

    function submitConfirmed(form, button) {
        form.dataset.confirmed = "1";
        if (typeof form.requestSubmit === "function") {
            form.requestSubmit(button && button.form === form ? button : undefined);
        } else {
            form.submit();
        }
    }

    // Fase capture supaya konfirmasi muncul sebelum skrip lain bereaksi (mis. mengunci tombol saat menyimpan).
    document.addEventListener("click", function (e) {
        var button = e.target.closest ? e.target.closest('button[type="submit"][data-confirm], input[type="submit"][data-confirm]') : null;
        if (!button || !button.form || button.disabled) {
            return;
        }
        if (button.form.dataset.confirmed === "1") {
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        window.confirmAction(button.getAttribute("data-confirm"), function () {
            submitConfirmed(button.form, button);
        }, { ok: okLabel(button), danger: isDanger(button.form, button) });
    }, true);

    document.addEventListener("submit", function (e) {
        var form = e.target;
        if (!form.matches || !form.matches("form[data-confirm]")) {
            if (form.dataset && form.dataset.confirmed === "1") {
                delete form.dataset.confirmed;
            }
            return;
        }
        if (form.dataset.confirmed === "1") {
            delete form.dataset.confirmed;
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        var button = e.submitter || form.querySelector('[type="submit"]');
        window.confirmAction(form.getAttribute("data-confirm"), function () {
            submitConfirmed(form, button);
        }, { ok: okLabel(button), danger: isDanger(form, button) });
    }, true);
})();

// Ambil lampiran di halaman ini agar unduhan tidak bergantung pada tab baru.
document.addEventListener("click", async function (event) {
    const link = event.target.closest("a[data-export-download]");
    if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (link.hasAttribute("aria-busy")) return;
    link.setAttribute("aria-busy", "true");
    link.classList.add("disabled");
    try {
        const response = await fetch(link.href, { redirect: "manual" });
        if (response.type === "opaqueredirect") {
            window.location.assign(link.href);
            return;
        }
        if (!response.ok || !response.headers.get("Content-Disposition")?.startsWith("attachment")) {
            throw new Error("Lampiran tidak tersedia");
        }
        const file = await response.blob();
        if (!file.size) throw new Error("File kosong");
        const anchor = document.createElement("a");
        anchor.href = URL.createObjectURL(file);
        anchor.download = link.download;
        document.body.append(anchor);
        anchor.click();
        anchor.remove();
        setTimeout(() => URL.revokeObjectURL(anchor.href), 60000);
    } catch {
        window.alert("File gagal diunduh. Muat ulang halaman dan coba lagi.");
    } finally {
        link.removeAttribute("aria-busy");
        link.classList.remove("disabled");
    }
});
