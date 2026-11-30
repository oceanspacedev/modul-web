@extends('layout.main_template')

@php
    use App\Support\UserGuide;

    // Pencarian per menu: nama menu, kelompoknya di menu samping, kata kunci, dan judul videonya.
    $searchText = fn (array $menu) => mb_strtolower(implode(' ', [
        $menu['label'], $groups[$menu['group']], $menu['keywords'], ...array_column($menu['videos'], 'title'),
    ]));

    // Panduan yang tampil saat halaman dibuka; menu lain dipilih lewat kotak cari.
    $defaultMenu = collect($menus)->firstWhere('id', 'masuk')['id'] ?? ($menus[0]['id'] ?? null);
@endphp

@section('content')
<style>
    .guide-search .search-field input { height: 44px; font-size: 1rem; }
    .guide-search .search-field .search-field-icon { font-size: 1rem; }
    .guide-search-box { position: relative; }
    .guide-options { position: absolute; left: 0; right: 0; top: calc(100% + 6px); z-index: 30; max-height: 380px; overflow-y: auto; padding: 6px; background: var(--surface-raised); border: 1px solid var(--ring); border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); }
    .guide-option { display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 10px; border: 0; border-radius: var(--radius-md); background: transparent; color: var(--gray-950); text-align: left; cursor: pointer; }
    .guide-option:hover, .guide-option.is-focus { background: var(--gray-100); }
    .guide-option-icon { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; flex-shrink: 0; border-radius: 8px; background: var(--gray-100); color: var(--gray-700); }
    .guide-option:hover .guide-option-icon, .guide-option.is-focus .guide-option-icon { background: var(--surface); }
    .guide-option.is-active .guide-option-icon { background: var(--primary-600); color: var(--on-primary, #09090b); }
    .guide-option-name { flex: 1; min-width: 0; font-size: .875rem; font-weight: 500; }
    .guide-option-meta { flex-shrink: 0; font-size: .75rem; color: var(--gray-500); }

    .guide-menu { scroll-margin-top: calc(var(--topbar-height, 57px) + 1rem); transition: box-shadow .3s ease; }
    .guide-menu.is-flash { box-shadow: 0 0 0 3px var(--primary-600); }
    .guide-menu-icon { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; margin-right: 10px; border-radius: 8px; background: var(--primary-50); color: var(--primary-700); }
    [data-theme="dark"] .guide-menu-icon { background: rgba(61, 223, 103, .12); color: var(--primary-500); }
    .guide-video-title { font-size: .9375rem; font-weight: 600; color: var(--gray-950); margin: 0 0 12px; }
    .guide-part + .guide-part { margin-top: 24px; padding-top: 24px; border-top: 1px solid var(--ring); }
    .guide-video { border-radius: var(--radius-lg); overflow: hidden; background: #0b0b0d; }
    .guide-video video { display: block; width: 100%; height: auto; aspect-ratio: 16 / 10; background: #0b0b0d; }
    .guide-video.is-phone { max-width: 280px; margin: 0 auto; }
    .guide-video.is-phone video { aspect-ratio: 420 / 860; }
    .guide-steps { list-style: none; margin: 0; padding: 0; }
    .guide-steps button { display: flex; gap: 10px; width: 100%; text-align: left; align-items: baseline; padding: 7px 10px; border: 0; border-radius: var(--radius-md); background: transparent; color: var(--gray-700); font-size: .875rem; line-height: 1.45; cursor: pointer; }
    .guide-steps button:hover { background: var(--gray-100); color: var(--gray-950); }
    .guide-steps button.is-current { background: var(--primary-50); color: var(--gray-950); }
    [data-theme="dark"] .guide-steps button.is-current { background: rgba(61, 223, 103, .12); }
    .guide-steps time { flex-shrink: 0; min-width: 32px; font-size: .75rem; font-variant-numeric: tabular-nums; font-weight: 600; color: var(--primary-700); }
    [data-theme="dark"] .guide-steps time { color: var(--primary-500); }
    .guide-tip { display: flex; gap: 8px; align-items: baseline; font-size: .8125rem; color: var(--gray-700); }
    .guide-tip i { color: #d97706; }
    .guide-faq summary { cursor: pointer; font-weight: 500; color: var(--gray-950); }
    .guide-faq p { margin: 6px 0 0; font-size: .875rem; color: var(--gray-700); }
</style>

<section class="content-header">
    <div class="container-fluid">
        <x-page-header title="Panduan Penggunaan" subtitle="Klik kotak cari untuk memilih menu yang ingin dipelajari" eyebrow="Bantuan" />
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <div class="card guide-search">
            <div class="card-body">
                <div class="guide-search-box" data-guide-box>
                    <div class="search-field">
                        <i class="fas fa-search search-field-icon" aria-hidden="true"></i>
                        <input type="search" placeholder="Cari menu, misalnya Daily Report, User, atau soal kuis..." aria-label="Cari menu"
                            autocomplete="off" role="combobox" aria-expanded="false" aria-controls="guideOptions" data-guide-search>
                    </div>
                    <div class="guide-options d-none" id="guideOptions" role="listbox" aria-label="Menu" data-guide-options>
                        @foreach ($menus as $menu)
                            <button type="button" class="guide-option" role="option" data-guide-option data-target="menu-{{ $menu['id'] }}" data-search="{{ $searchText($menu) }}">
                                <span class="guide-option-icon"><i class="{{ $menu['icon'] }}" aria-hidden="true"></i></span>
                                <span class="guide-option-name text-truncate">{{ $menu['label'] }}</span>
                                <span class="guide-option-meta">{{ $groups[$menu['group']] }} · {{ count($menu['videos']) }} video</span>
                            </button>
                        @endforeach
                        <p class="text-muted small text-center my-3 d-none" data-guide-empty>Menu tidak ditemukan. Coba kata lain, misalnya pelatihan atau laporan.</p>
                    </div>
                </div>
            </div>
        </div>

        @foreach ($menus as $menu)
            @php($isDefault = $menu['id'] === $defaultMenu)
            <div class="card guide-menu {{ $isDefault ? '' : 'd-none' }}" id="menu-{{ $menu['id'] }}" data-guide-menu>
                <div class="card-header">
                    <h3 class="card-title d-flex align-items-center">
                        <span class="guide-menu-icon"><i class="{{ $menu['icon'] }}" aria-hidden="true"></i></span>{{ $menu['label'] }}
                    </h3>
                    <div class="card-tools d-flex align-items-center gap-2">
                        <span class="badge badge-light border">{{ $groups[$menu['group']] }}</span>
                        <span class="badge badge-secondary"><i class="far fa-clock mr-1" aria-hidden="true"></i>{{ UserGuide::clock($menu['duration']) }}</span>
                        <button type="button" class="btn btn-default btn-xs" data-guide-back><i class="fas fa-th-large mr-1" aria-hidden="true"></i>Pilih menu lain</button>
                    </div>
                </div>
                <div class="card-body">
                    @foreach ($menu['videos'] as $video)
                        <div class="guide-part" data-guide-part>
                            @if (count($menu['videos']) > 1)
                                <h4 class="guide-video-title">{{ $loop->iteration }}. {{ $video['title'] }}</h4>
                            @endif
                            <div class="row">
                                <div class="{{ $video['phone'] ? 'col-lg-4' : 'col-lg-7' }} mb-3 mb-lg-0">
                                    <div class="guide-video {{ $video['phone'] ? 'is-phone' : '' }}">
                                        <video controls preload="none" playsinline data-poster="{{ UserGuide::videoUrl($video['id'], 'jpg') }}"
                                            @if ($isDefault) poster="{{ UserGuide::videoUrl($video['id'], 'jpg') }}" @endif
                                            aria-label="Video panduan: {{ $video['title'] }}" data-guide-video>
                                            <source src="{{ UserGuide::videoUrl($video['id'], 'webm') }}" type="video/webm">
                                            Peramban Anda tidak dapat memutar video ini.
                                        </video>
                                    </div>
                                </div>
                                <div class="{{ $video['phone'] ? 'col-lg-8' : 'col-lg-5' }} min-w-0">
                                    <ol class="guide-steps" aria-label="Langkah di video {{ $video['title'] }}">
                                        @foreach ($video['chapters'] as $chapter)
                                            <li>
                                                <button type="button" data-seek="{{ $chapter['t'] }}">
                                                    <time>{{ UserGuide::clock($chapter['t']) }}</time><span>{{ $chapter['label'] }}</span>
                                                </button>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="card-footer">
                    <p class="guide-tip mb-0"><i class="far fa-lightbulb" aria-hidden="true"></i><span>{!! $menu['tip'] !!}</span></p>
                </div>
            </div>
        @endforeach

        <div class="card" id="masalah-umum">
            <div class="card-header">
                <h3 class="card-title">Masalah umum</h3>
            </div>
            <ul class="list-group list-group-flush guide-faq">
                @foreach ($faq as [$question, $answer])
                    <li class="list-group-item">
                        <details>
                            <summary>{{ $question }}</summary>
                            <p>{{ $answer }}</p>
                        </details>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

<script>
    (function () {
        // Klik langkah: lompat ke detik itu dan putar. Langkah yang sedang tampil di video ikut disorot.
        document.querySelectorAll('[data-guide-part]').forEach(function (part) {
            var video = part.querySelector('[data-guide-video]');
            var buttons = Array.prototype.slice.call(part.querySelectorAll('[data-seek]'));

            // Server tanpa dukungan Range (mis. server PHP bawaan) tidak bisa melompat ke tengah video; video panduan
            // kecil (sekitar 1 MB), jadi muat utuh sekali lalu lompat.
            var whole = null;
            function seekable() {
                return video.seekable.length > 0 && video.seekable.end(0) > 0;
            }
            function loadWhole() {
                whole = whole || fetch(video.querySelector('source').src)
                    .then(function (response) { return response.blob(); })
                    .then(function (blob) {
                        return new Promise(function (resolve) {
                            video.addEventListener('loadedmetadata', resolve, { once: true });
                            video.src = URL.createObjectURL(blob);
                        });
                    });
                return whole;
            }

            buttons.forEach(function (button) {
                button.addEventListener('click', function () {
                    var seek = parseFloat(button.dataset.seek) || 0;
                    var go = function () {
                        if (seek > 0 && !seekable()) {
                            loadWhole().then(function () { video.currentTime = seek; video.play().catch(function () {}); });
                            return;
                        }
                        video.currentTime = seek;
                        video.play().catch(function () {});
                    };
                    if (video.readyState >= 1) { go(); } else { video.addEventListener('loadedmetadata', go, { once: true }); video.load(); }
                });
            });

            video.addEventListener('timeupdate', function () {
                var current = null;
                buttons.forEach(function (button) { if (video.currentTime + 0.25 >= parseFloat(button.dataset.seek)) current = button; });
                buttons.forEach(function (button) { button.classList.toggle('is-current', button === current); });
            });

            // Hanya satu video berputar sekaligus.
            video.addEventListener('play', function () {
                document.querySelectorAll('[data-guide-video]').forEach(function (other) { if (other !== video) other.pause(); });
            });
        });

        // Satu menu tampil sekaligus: awalnya panduan Masuk; menu lain dipilih dari daftar di kotak cari.
        var box = document.querySelector('[data-guide-box]');
        var search = document.querySelector('[data-guide-search]');
        var list = document.querySelector('[data-guide-options]');
        var options = Array.prototype.slice.call(document.querySelectorAll('[data-guide-option]'));
        var menus = Array.prototype.slice.call(document.querySelectorAll('[data-guide-menu]'));
        var empty = document.querySelector('[data-guide-empty]');
        var focusIndex = -1;
        var openId = (menus.find(function (menu) { return !menu.classList.contains('d-none'); }) || {}).id || null;

        function open(id, scroll) {
            var target = document.getElementById(id);
            if (!target) return;
            openId = id;
            menus.forEach(function (menu) {
                var show = menu === target;
                menu.classList.toggle('d-none', !show);
                menu.querySelectorAll('video').forEach(function (video) {
                    if (show && !video.poster) video.poster = video.dataset.poster;
                    if (!show) video.pause();
                });
            });
            options.forEach(function (option) { option.classList.toggle('is-active', option.dataset.target === openId); });
            history.replaceState(null, '', '#' + openId);
            if (scroll) {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                target.classList.add('is-flash');
                setTimeout(function () { target.classList.remove('is-flash'); }, 1200);
            }
        }

        function visibleOptions() {
            return options.filter(function (option) { return !option.classList.contains('d-none'); });
        }

        function setFocus(index) {
            var visible = visibleOptions();
            focusIndex = visible.length ? (index + visible.length) % visible.length : -1;
            options.forEach(function (option) { option.classList.remove('is-focus'); });
            if (focusIndex >= 0) {
                visible[focusIndex].classList.add('is-focus');
                visible[focusIndex].scrollIntoView({ block: 'nearest' });
            }
        }

        function showList(show) {
            list.classList.toggle('d-none', !show);
            search.setAttribute('aria-expanded', show ? 'true' : 'false');
            if (!show) setFocus(-1);
        }

        function filter() {
            var words = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            options.forEach(function (option) {
                option.classList.toggle('d-none', !words.every(function (word) { return option.dataset.search.indexOf(word) !== -1; }));
            });
            empty.classList.toggle('d-none', visibleOptions().length > 0);
            setFocus(words.length ? 0 : -1);
        }

        function choose(option) {
            open(option.dataset.target, true);
            search.value = '';
            filter();
            showList(false);
            search.blur();
        }

        search.addEventListener('focus', function () { filter(); showList(true); });
        search.addEventListener('click', function () { showList(true); });
        search.addEventListener('input', function () { filter(); showList(true); });
        search.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                showList(true);
                setFocus(focusIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                var visible = visibleOptions();
                var picked = visible[focusIndex] || (visible.length === 1 ? visible[0] : null);
                if (picked) { event.preventDefault(); choose(picked); }
            } else if (event.key === 'Escape') {
                showList(false);
                search.blur();
            }
        });
        options.forEach(function (option) {
            option.addEventListener('mousedown', function (event) { event.preventDefault(); });
            option.addEventListener('click', function () { choose(option); });
        });
        document.addEventListener('click', function (event) { if (!box.contains(event.target)) showList(false); });

        document.querySelectorAll('[data-guide-back]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                // Jangan sampai klik ini terbaca sebagai klik di luar kotak cari (yang menutup daftar menu).
                event.stopPropagation();
                window.scrollTo({ top: 0, behavior: 'smooth' });
                search.focus();
                showList(true);
            });
        });

        // Link berakhiran #menu-... langsung membuka menu itu.
        if (location.hash.indexOf('#menu-') === 0 && document.getElementById(location.hash.slice(1))) open(location.hash.slice(1), true);
        else if (openId) options.forEach(function (option) { option.classList.toggle('is-active', option.dataset.target === openId); });
    })();
</script>
@endsection
