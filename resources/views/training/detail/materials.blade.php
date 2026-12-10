<section class="training-panel" id="materi" aria-labelledby="training-materials-title" data-training-panel @if($activeSection !== 'materi') hidden @endif>
    <header class="training-panel-header">
        <h2 class="training-section-title" id="training-materials-title">Materi pelatihan</h2>
        <div class="training-panel-actions">
            @if($training->hasQuiz())
                <a href="{{ route('training.questions.index', [$training, 'open_ai' => 1]) }}" class="btn btn-sm btn-default">
                    Buat Soal AI
                </a>
            @endif
            <button type="button" class="btn btn-sm btn-default" data-toggle="modal" data-target="#attachDocumentModal">
                Lampirkan Dokumen
            </button>
        </div>
    </header>

    <div class="training-panel-body">
        @if($training->description)
            <p class="training-material-description text-break">{{ $training->description }}</p>
        @endif

        <h3 class="training-material-heading">Rekaman video</h3>
        @if($training->video)
            <div class="training-material-item">
                <span class="training-material-icon is-video" aria-hidden="true"><i class="fas fa-play"></i></span>
                <div class="min-w-0">
                    <a href="{{ route('video.show', $training->video) }}" class="d-block text-break font-weight-bold">{{ $training->video->title }}</a>
                    <span class="text-muted text-sm">{{ $training->video->views_count }} kali ditonton · {{ $training->video->created_at->format('d M Y') }}</span>
                </div>
                <button type="button" class="btn btn-sm btn-default ml-auto" data-toggle="modal" data-target="#uploadTrainingVideoModal">Ganti Video</button>
            </div>
        @else
            <div class="training-material-empty">
                <span class="training-material-icon is-video" aria-hidden="true"><i class="fas fa-video"></i></span>
                <div class="min-w-0">
                    <strong>Belum ada rekaman.</strong>
                    <span class="text-muted text-sm d-block">Unggah rekaman sesi atau tempel tautannya supaya peserta bisa menonton ulang.</span>
                </div>
                <button type="button" class="btn btn-sm btn-default ml-auto" data-toggle="modal" data-target="#uploadTrainingVideoModal">Unggah Video</button>
            </div>
        @endif

        <h3 class="training-material-heading">Dokumen <span class="training-section-count">({{ $training->documents->count() }})</span></h3>
        @if($training->documents->isEmpty())
            <div class="training-material-empty">
                <span class="training-material-icon" aria-hidden="true"><i class="fas fa-file-alt"></i></span>
                <div class="min-w-0">
                    <strong>Belum ada dokumen terlampir.</strong>
                    <span class="text-muted text-sm d-block">Lampirkan materi dari Dokumen agar peserta bisa membukanya dari portal.</span>
                </div>
                <button type="button" class="btn btn-sm btn-default ml-auto" data-toggle="modal" data-target="#attachDocumentModal">Lampirkan Dokumen</button>
            </div>
        @else
            <ul class="list-unstyled mb-0">
                @foreach($training->documents as $doc)
                    @php
                        $latestVersion = $doc->versions->first();
                        $fileUrl = $latestVersion?->file_url ?? $doc->file_url;
                    @endphp
                    <li class="training-material-item">
                        <span class="training-material-icon" aria-hidden="true"><i class="fas fa-file-alt"></i></span>
                        <div class="min-w-0">
                            <a href="{{ $fileUrl }}" target="_blank" rel="noopener" class="d-block text-break font-weight-bold">{{ $doc->name }}</a>
                            <span class="text-muted text-sm">{{ $doc->dokumentype->name ?? 'Dokumen' }} · v{{ $doc->version ?? $latestVersion?->version_number ?? 1 }}</span>
                        </div>
                        <div class="d-flex align-items-center flex-wrap gap-2 ml-auto">
                            @if($canImportDocumentQuestions && $doc->quizModule?->hasQuiz() && $doc->quizModule->questions_count > 0)
                                <a href="{{ route('training.questions.index', ['training' => $training, 'quiz_document' => $doc->id]) }}" class="btn btn-sm btn-default">
                                    Ambil Soal
                                </a>
                            @endif
                            <form action="{{ route('training.detach-document', [$training, $doc]) }}" method="POST" class="m-0" data-confirm="{{ 'Lepas dokumen '.$doc->name.' dari pelatihan ini?' }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-default text-danger" aria-label="Lepas {{ $doc->name }}">Lepas</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
