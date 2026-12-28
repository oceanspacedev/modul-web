@extends('layout.main_template')

@section('content')
<style>
.video-card { transition: border-color 0.15s ease; }
.video-card:hover { border-color: var(--gray-300) !important; }
.video-thumb {
    position: relative;
    display: block;
    height: 190px;
    background: var(--gray-900);
    border-radius: var(--radius-xl) var(--radius-xl) 0 0;
    overflow: hidden;
}
/* Letterbox behind a thumbnail stays dark in both themes (--gray-900 inverts to near-white). */
[data-theme="dark"] .video-thumb { background: var(--black); }
.video-thumb-empty {
    background: var(--gray-100);
    color: var(--gray-500);
}
.video-thumb-play {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}
.video-thumb-play span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.92);
    color: var(--black);
    box-shadow: var(--shadow-xs);
    transition: transform 0.15s ease;
}
.video-thumb:hover .video-thumb-play span { transform: scale(1.08); }
.video-thumb-tag {
    position: absolute;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 0.125rem 0.5rem;
    border-radius: var(--radius-md);
    font-size: 0.6875rem;
    font-weight: 500;
    background: rgba(9, 9, 11, 0.7);
    color: var(--white);
}
.video-thumb-tag.is-top { top: 8px; left: 8px; max-width: calc(100% - 16px); background: var(--surface-raised); color: var(--gray-950); box-shadow: 0 0 0 1px var(--ring); }
.video-thumb-tag.is-bottom { bottom: 8px; right: 8px; }
.video-card-title a { color: var(--gray-950); }
.video-card-title a:hover { color: var(--primary-700); text-decoration: none; }
</style>

<section class="content-header">
    <div class="@auth container-fluid @else container @endauth">
        <x-page-header :title="$app ? $title : 'Galeri Video Materi'"
            :subtitle="$app ? 'Cara memakai '.$app->name.', bisa ditonton ulang kapan saja.' : 'Tonton dan pelajari video materi pembelajaran kapan saja.'"
            eyebrow="Video Materi">
            <x-slot:actions>
                @if ($app?->url)
                    <a href="{{ $app->url }}" class="btn btn-default">
                        <i class="fas fa-external-link-alt"></i> Buka {{ $app->name }}
                    </a>
                @endif
                @if ($reorderable->count() > 1)
                    <button type="button" class="btn btn-default" data-toggle="modal" data-target="#videoOrderModal">
                        <i class="fas fa-sort"></i> Atur Urutan
                    </button>
                @endif
                @can('create', App\Models\Video::class)
                    <a href="{{ route('video.create') }}" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Tambah Video
                    </a>
                @endcan
            </x-slot:actions>
        </x-page-header>
    </div>
</section>

<section class="content">
    <div class="@auth container-fluid @else container @endauth">
        <x-flash />

        <div class="card">
            <div class="card-header filter-toolbar">
                <form action="{{ route('video.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2 w-100 m-0" role="search">
                    {{-- Tamu yang datang dari link sebuah aplikasi tetap di video aplikasi itu. --}}
                    @if ($app && auth()->guest())
                        <input type="hidden" name="app" value="{{ $app->code }}">
                    @elseif ($app || $applications->isNotEmpty())
                        <select name="app" class="custom-select custom-select-sm" style="width: 170px;" onchange="this.form.submit()" aria-label="Aplikasi">
                            <option value="">Semua video</option>
                            @foreach ($applications->when($app, fn ($list) => $list->push($app)->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)) as $application)
                                <option value="{{ $application->code }}" @selected($app?->is($application))>{{ $application->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <x-search-field placeholder="Cari video..." class="ml-auto" style="width: 280px; max-width: 100%;"
                        :clear-url="route('video.index', array_filter(['app' => $app?->code]))" />
                </form>
            </div>

        {{-- Video Grid --}}
        @if ($videos->isEmpty())
                <x-empty-state icon="fa-film" title="Belum ada video"
                    :text="request('search') ? 'Tidak ada video yang cocok dengan kata kunci “'.request('search').'”.' : ($app ? 'Belum ada video panduan untuk '.$app->name.'.' : 'Saat ini belum ada video materi yang diunggah.')">
                    @can('create', App\Models\Video::class)
                        <a href="{{ route('video.create') }}" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Tambah Video Pertama
                        </a>
                    @endcan
                </x-empty-state>
        @else
            <div class="card-body pb-0">
            <div class="row">
                @foreach ($videos as $v)
                    <div class="col-xl-4 col-md-6 col-12 mb-4 d-flex align-items-stretch">
                        <div class="card h-100 w-100 mb-0 video-card">
                            {{-- Video Poster / Preview Box --}}
                            <a href="{{ route('video.show', array_filter(['video' => $v->id, 'app' => $app?->code])) }}" class="video-thumb">
                                @if($v->thumbnail_url)
                                    <img src="{{ $v->thumbnail_url }}" alt="{{ $v->title }}" class="w-100 h-100" style="object-fit: cover;">
                                @elseif($v->isFile() && ! $v->activeQuiz())
                                    <video src="{{ $v->video_url }}#t=1" preload="metadata" class="w-100 h-100" style="object-fit: cover;"></video>
                                @else
                                    <div class="w-100 h-100 video-thumb-empty"></div>
                                @endif

                                {{-- Play Button Overlay --}}
                                <div class="video-thumb-play">
                                    <span><i class="fas fa-play ml-1"></i></span>
                                </div>

                                @if($quiz = $v->activeQuiz())
                                    <span class="video-thumb-tag is-top">
                                        <i class="fas fa-clipboard-check"></i>
                                        {{ collect([$quiz->has_pretest ? 'Pretest' : null, $quiz->has_posttest ? 'Posttest' : null])->filter()->join(' & ') }}
                                    </span>
                                @elseif($v->applications->isNotEmpty() && auth()->user()?->can('update', $v))
                                    <span class="video-thumb-tag is-top">
                                        <i class="fas fa-th-large"></i> {{ $v->applications->implode('name', ', ') }}
                                    </span>
                                @endif

                                {{-- Type / size badge --}}
                                <span class="video-thumb-tag is-bottom">
                                    @if($v->isLink())
                                        @if(str_contains(strtolower($v->video_link), 'youtube') || str_contains(strtolower($v->video_link), 'youtu.be'))
                                            <i class="fab fa-youtube"></i> YouTube
                                        @elseif(str_contains(strtolower($v->video_link), 'drive.google.com'))
                                            <i class="fab fa-google-drive"></i> Google Drive
                                        @else
                                            <i class="fas fa-link"></i> Link Video
                                        @endif
                                    @else
                                        <i class="fas fa-file-video"></i> {{ $v->file_size ?? 'File Video' }}
                                    @endif
                                </span>
                            </a>

                            {{-- Card Body --}}
                            <div class="card-body d-flex flex-column p-3">
                                <h3 class="video-card-title text-sm font-weight-bold text-break mb-1" title="{{ $v->title }}">
                                    <a href="{{ route('video.show', array_filter(['video' => $v->id, 'app' => $app?->code])) }}">
                                        {{ Str::limit($v->title, 55) }}
                                    </a>
                                </h3>

                                <p class="text-muted small text-break flex-grow-1 mb-3">
                                    {{ Str::limit($v->description ?? 'Tidak ada deskripsi.', 90) }}
                                </p>

                                <div class="d-flex justify-content-between align-items-center text-muted text-xs mt-auto">
                                    <span>
                                        <i class="far fa-calendar-alt mr-1"></i> {{ $v->created_at->format('d M Y') }}
                                    </span>
                                    <span>
                                        <i class="far fa-eye mr-1"></i> {{ $v->views_count }} ditonton
                                    </span>
                                </div>
                            </div>

                            {{-- Card Footer --}}
                            @can('update', $v)
                            <div class="card-footer d-flex flex-wrap justify-content-end align-items-center gap-1 px-3 py-2">
                                @if($v->quizModule && ($v->quizModule->has_pretest || $v->quizModule->has_posttest))
                                    <a href="{{ $v->quizModule->url('questions.index') }}" class="btn btn-default btn-xs" title="Soal pretest/posttest">
                                        Soal Kuis
                                    </a>
                                @endif
                                <a href="{{ route('video.edit', $v->id) }}" class="btn btn-default btn-xs" title="Edit Video">
                                    Edit
                                </a>
                                <button type="button" class="btn btn-default btn-xs text-danger" title="Hapus Video"
                                    data-destroy-url="{{ route('video.destroy', $v->id) }}"
                                    data-video-title="{{ $v->title }}"
                                    onclick="confirmDelete(this.dataset.destroyUrl, this.dataset.videoTitle)">
                                    Hapus
                                </button>
                            </div>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>

            </div>

            <x-list-footer :items="$videos" noun="video" />
        @endif
        </div>
    </div>
</section>

@if ($reorderable->count() > 1)
<div class="modal fade" id="videoOrderModal" tabindex="-1" role="dialog" aria-labelledby="videoOrderModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
        <form action="{{ route('video.reorder', $app) }}" method="POST" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title" id="videoOrderModalTitle">Urutan Video {{ $app->name }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Urutan ini dipakai di halaman ini dan di aplikasinya. Video baru masuk paling akhir.</p>
                <ol class="list-group" id="videoOrderList">
                    @foreach ($reorderable as $video)
                        <li class="list-group-item d-flex align-items-center justify-content-between gap-2 py-2">
                            <input type="hidden" name="videos[]" value="{{ $video->id }}">
                            <span class="min-w-0">
                                <span class="badge badge-secondary mr-1" data-order-number>{{ $loop->iteration }}</span>
                                <span class="text-sm font-weight-bold text-break">{{ $video->title }}</span>
                            </span>
                            <span class="d-inline-flex gap-1 flex-shrink-0">
                                <button type="button" class="btn btn-default btn-xs" data-order-move="-1" title="Naikkan" aria-label="Naikkan {{ $video->title }}"><i class="fas fa-arrow-up"></i></button>
                                <button type="button" class="btn btn-default btn-xs" data-order-move="1" title="Turunkan" aria-label="Turunkan {{ $video->title }}"><i class="fas fa-arrow-down"></i></button>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Urutan</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- MODAL DELETE CONFIRMATION --}}
@auth
<form id="deleteVideoForm" action="" method="POST" style="display: none;">
    @csrf
    @method('DELETE')
</form>
@endauth
@endsection

@auth
@section('footer')
<script>
function confirmDelete(destroyUrl, title) {
    window.confirmAction('Hapus video "' + title + '"? Data dan file akan dihapus permanen.', function () {
        var form = document.getElementById('deleteVideoForm');
        form.action = destroyUrl;
        form.submit();
    }, { ok: 'Hapus', danger: true });
}

// Dialog Atur Urutan: tombol naik/turun memindahkan baris; urutannya terkirim lewat input videos[].
(function () {
    const list = document.getElementById('videoOrderList');
    if (!list) return;

    function refresh() {
        Array.from(list.children).forEach(function (item, index, items) {
            item.querySelector('[data-order-number]').textContent = index + 1;
            item.querySelector('[data-order-move="-1"]').disabled = index === 0;
            item.querySelector('[data-order-move="1"]').disabled = index === items.length - 1;
        });
    }

    list.addEventListener('click', function (event) {
        const button = event.target.closest('[data-order-move]');
        if (!button) return;
        const item = button.closest('li');
        if (button.dataset.orderMove === '-1') {
            list.insertBefore(item, item.previousElementSibling);
        } else {
            list.insertBefore(item.nextElementSibling, item);
        }
        refresh();
        button.focus();
    });

    refresh();
})();
</script>
@endsection
@endauth
