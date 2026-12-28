<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVideoCommentRequest;
use App\Http\Requests\StoreVideoRequest;
use App\Http\Requests\UpdateVideoRequest;
use App\Models\Application;
use App\Models\Video;
use App\Models\VideoComment;
use App\Services\MaterialQuizService;
use App\Support\LearningModuleProgress;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Authorize('create', Video::class, only: ['create', 'store'])]
#[Authorize('update', 'video', only: ['edit', 'update', 'source'])]
#[Authorize('delete', 'video', only: ['destroy'])]
#[Authorize('Update:Video', only: ['reorder'])]
#[Authorize('create', VideoComment::class, only: ['storeComment'])]
#[Authorize('delete', 'comment', only: ['destroyComment'])]
class VideoController extends Controller
{
    public function __construct(private MaterialQuizService $materialQuiz) {}

    /**
     * Display a listing of videos (public). ?app=... is the guide page of one application, which that application
     * links to.
     */
    public function index(Request $request): View
    {
        $app = $this->requestedApp($request);
        $query = ($app ? $app->orderedVideos() : Video::latest())->with(['quizModule', 'applications']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return view('video.index', [
            'title' => $app ? 'Video Panduan '.$app->name : 'Galeri Video',
            'active' => 'video',
            'app' => $app,
            'applications' => Application::active()->has('videos')->orderBy('name')->get(),
            'reorderable' => $app && $request->user()?->can('Update:Video') ? $app->orderedVideos()->get(['videos.id', 'title']) : collect(),
            'videos' => $query->paginate(12)->withQueryString(),
            'search' => $request->search,
        ]);
    }

    /**
     * Show single video player page (public). A video with an active pretest/posttest needs a signed-in user, and
     * the pretest (when enabled) comes before the video for everyone; video managers can open ?preview=1 to check
     * the video without taking it. Opened from an application's guide page (?app=...), it stays within those videos.
     */
    public function show(Request $request, Video $video): View|RedirectResponse
    {
        $app = $this->requestedApp($request);

        $video->load([
            'training',
            'quizModule.items.materialable',
            'comments' => fn ($q) => $q->with([
                'video.training',
                'user.divisi',
                'user.roles',
                'replies.video.training',
                'replies.user.divisi',
                'replies.user.roles',
            ]),
        ])->loadCount('allComments');

        $request->user()?->loadMissing(['divisi', 'roles']);

        $quiz = $video->activeQuiz();
        $quizProgress = null;

        if ($quiz) {
            if (! $request->user()) {
                return to_route('login', ['redirect' => $request->getRequestUri()]);
            }

            $quizProgress = LearningModuleProgress::for($quiz, $request->user());

            $isPreview = $request->boolean('preview') && $request->user()->can('update', $video);

            if ($quizProgress->needsPretest() && ! $isPreview) {
                return redirect($quiz->url('quiz', ['phase' => 'pretest']))
                    ->with('info', 'Kerjakan pretest terlebih dahulu sebelum menonton video ini.');
            }
        }

        $video->increment('views_count');

        return view('video.show', [
            'title' => $video->title,
            'active' => 'video',
            'app' => $app,
            'video' => $video,
            'quiz' => $quiz,
            'quizProgress' => $quizProgress,
            'otherVideos' => $app
                ? $this->videosAfter($video, $app)
                : Video::with('quizModule')->whereKeyNot($video->id)->latest()->take(6)->get(),
        ]);
    }

    /**
     * The application's next videos in its own order, starting again from the first after the last one.
     *
     * @return Collection<int, Video>
     */
    private function videosAfter(Video $video, Application $app): Collection
    {
        $videos = $app->orderedVideos()->with('quizModule')->get();
        $index = $videos->search(fn (Video $other) => $other->is($video));

        return $videos->slice($index === false ? 0 : $index + 1)->concat($videos->take((int) $index))->take(6);
    }

    /**
     * Save the order of an application's videos, used by its guide page and by the application itself.
     */
    public function reorder(Request $request, Application $application): RedirectResponse
    {
        $data = $request->validate(['videos' => ['required', 'list'], 'videos.*' => ['integer', 'distinct']]);

        DB::transaction(function () use ($application, $data) {
            foreach ($data['videos'] as $index => $id) {
                $application->videos()->updateExistingPivot($id, ['position' => $index + 1]);
            }
        });

        return redirect($application->guideUrl())->with('success', "Urutan video {$application->name} disimpan");
    }

    /**
     * The application whose code is in ?app=..., or null for the whole gallery.
     */
    private function requestedApp(Request $request): ?Application
    {
        $code = $request->query('app');

        return blank($code) ? null : Application::active()->where('code', $code)->firstOrFail();
    }

    public function create(): View
    {
        return view('video.create', [
            'title' => 'Tambah Video Baru',
            'active' => 'video',
            'applications' => Application::active()->orderBy('name')->get(),
        ]);
    }

    /**
     * Store an uploaded video or link. Uploading from a training page replaces that training's video.
     */
    public function store(StoreVideoRequest $request): RedirectResponse
    {
        $redirectTo = SafeRedirect::to($request->validated('redirect_to'), route('video.index'));

        // Debounce: prevent duplicate rapid submissions within 10 seconds
        $lockKey = 'video_upload_lock_'.$request->user()->id.'_'.md5($request->title.'_'.$request->training_id);
        if (! cache()->add($lockKey, true, now()->addSeconds(10))) {
            return redirect($redirectTo)->with('info', 'Video Anda sedang diproses atau sudah berhasil disimpan.');
        }

        $isLink = $request->validated('video_type') === 'link';
        $videoFile = $request->file('video_file');
        $videoPath = ! $isLink && $videoFile ? $this->storeUpload($videoFile, 'videos') : null;
        $thumbnailPath = $request->hasFile('thumbnail') ? $this->storeUpload($request->file('thumbnail'), 'videos/thumbnails', 'thumbnail') : null;

        $attributes = [
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'video_type' => $request->validated('video_type'),
            'video_link' => $isLink ? $request->validated('video_link') : null,
        ];

        $existingVideo = $request->filled('training_id')
            ? Video::where('training_id', $request->validated('training_id'))->first()
            : null;

        if ($existingVideo) {
            if ($videoPath && $existingVideo->video_file) {
                Storage::delete($existingVideo->video_file);
            }
            if ($thumbnailPath && $existingVideo->thumbnail) {
                Storage::delete($existingVideo->thumbnail);
            }

            $existingVideo->update([
                ...$attributes,
                'video_file' => $videoPath ?? ($isLink ? null : $existingVideo->video_file),
                'thumbnail' => $thumbnailPath ?? $existingVideo->thumbnail,
                'file_size' => $videoFile ? $this->formatBytes($videoFile->getSize()) : ($isLink ? null : $existingVideo->file_size),
            ]);

            return redirect($redirectTo)->with('success', 'Video materi pelatihan berhasil diperbarui!');
        }

        $video = Video::create([
            ...$attributes,
            'training_id' => $request->validated('training_id'),
            'video_file' => $videoPath,
            'thumbnail' => $thumbnailPath,
            'file_size' => $videoPath ? $this->formatBytes($videoFile->getSize()) : null,
        ]);
        $video->applications()->sync($request->validated('application_ids') ?? []);

        $quiz = $this->materialQuiz->sync($video, $request->validated('quiz'));
        if ($this->materialQuiz->needsQuestions($quiz)) {
            return redirect($quiz->url('questions.index'))
                ->with('success', 'Video berhasil diunggah! Tambahkan soal agar pretest/posttest aktif.');
        }

        return redirect($redirectTo)->with('success', 'Video materi pelatihan berhasil diunggah!');
    }

    public function edit(Video $video): View
    {
        $video->loadMissing(['quizModule', 'applications']);

        return view('video.edit', [
            'title' => 'Edit Video: '.$video->title,
            'active' => 'video',
            'video' => $video,
            'quiz' => $video->quizModule,
            // Yang nonaktif tetap terlihat di video yang memakainya, supaya tidak terlepas diam-diam saat disimpan.
            'applications' => Application::active()->orderBy('name')->get()
                ->merge($video->applications)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ]);
    }

    /**
     * The uploaded file streamed through the app (same origin), so the edit form can grab a frame as cover; a
     * signed storage URL on another domain cannot be drawn to a canvas.
     */
    public function source(Video $video): StreamedResponse
    {
        abort_unless($video->isFile() && $video->video_file && Storage::exists($video->video_file), 404);

        return Storage::response($video->video_file);
    }

    public function update(UpdateVideoRequest $request, Video $video): RedirectResponse
    {
        $video->fill($request->safe()->only(['title', 'description', 'video_type']));

        if ($request->validated('video_type') === 'link') {
            $this->deleteStoredFile($video->video_file);
            $video->video_file = null;
            $video->file_size = null;
            $video->video_link = $request->validated('video_link');
        } else {
            $video->video_link = null;

            if ($request->hasFile('video_file')) {
                $newPath = $this->storeUpload($request->file('video_file'), 'videos');
                $this->deleteStoredFile($video->video_file);
                $video->file_size = $this->formatBytes($request->file('video_file')->getSize());
                $video->video_file = $newPath;
            }
        }

        if ($request->hasFile('thumbnail')) {
            $newPath = $this->storeUpload($request->file('thumbnail'), 'videos/thumbnails', 'thumbnail');
            $this->deleteStoredFile($video->thumbnail);
            $video->thumbnail = $newPath;
        }

        $video->save();
        $video->applications()->sync($request->validated('application_ids') ?? []);

        $quiz = $this->materialQuiz->sync($video, $request->validated('quiz'));
        if ($this->materialQuiz->needsQuestions($quiz)) {
            return redirect($quiz->url('questions.index'))
                ->with('success', 'Video berhasil diperbarui! Tambahkan soal agar pretest/posttest aktif.');
        }

        return to_route('video.index')->with('success', 'Video berhasil diperbarui!');
    }

    public function destroy(Video $video): RedirectResponse
    {
        $this->deleteStoredFile($video->video_file);
        $this->deleteStoredFile($video->thumbnail);

        // Riwayat nilai kuis video tetap tersimpan (soft delete).
        $video->quizModule()->first()?->delete();
        $video->delete();

        return to_route('video.index')->with('success', 'Video berhasil dihapus!');
    }

    /**
     * Store a comment or a reply on a video. Replies are kept one level deep.
     */
    public function storeComment(StoreVideoCommentRequest $request, Video $video): RedirectResponse
    {
        $parentId = null;
        if ($request->filled('parent_id')) {
            $parent = $video->allComments()->findOrFail($request->validated('parent_id'));
            $parentId = $parent->parent_id ?: $parent->id;
        }

        $video->allComments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $parentId,
            'comment' => $request->validated('comment'),
        ]);

        return redirect(route('video.show', $video).'#comments')
            ->with('success', $parentId ? 'Balasan berhasil dikirim!' : 'Pertanyaan / komentar berhasil dikirim!');
    }

    /**
     * Delete a comment (by its author or an administrator).
     */
    public function destroyComment(VideoComment $comment): RedirectResponse
    {
        $comment->delete();

        return redirect(route('video.show', $comment->video_id).'#comments')
            ->with('success', 'Komentar berhasil dihapus.');
    }

    /**
     * Store with a random name and an extension derived from the file contents, not the client name.
     * The disk does not throw on write failures, so a false result is turned into a form error
     * instead of saving a video record without a file.
     */
    private function storeUpload(UploadedFile $file, string $directory, string $field = 'video_file'): string
    {
        $path = $file->storeAs($directory, Str::random(20).'.'.$file->extension());

        if ($path === false) {
            throw ValidationException::withMessages([
                $field => 'File gagal disimpan ke storage server. Silakan coba lagi atau hubungi administrator.',
            ]);
        }

        return $path;
    }

    private function deleteStoredFile(?string $path): void
    {
        if ($path && Storage::exists($path)) {
            Storage::delete($path);
        }
    }

    private function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, $precision).' '.$units[$pow];
    }
}
