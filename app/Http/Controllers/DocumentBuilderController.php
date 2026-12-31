<?php

namespace App\Http\Controllers;

use App\Jobs\AiTask;
use App\Jobs\GenerateDocumentDraft;
use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\OdDocument;
use App\Models\OdDocumentAttachment;
use App\Models\OdDocumentStatus;
use App\Support\Ai\AiSettings;
use App\Support\DocumentBuilderContent;
use App\Support\DocumentBuilderTemplates;
use App\Support\DocumentDraftTable;
use App\Support\DocumentDraftWord;
use App\Support\JobDescription;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dokumen Builder (tim OD): pilih kategori dokumen, isi form bertahap, AI menyusun isinya, lalu draf diedit per bagian
 * dan diekspor ke Word atau dicetak ke PDF. Staff hanya mengelola draf buatannya, Leader semua draf.
 */
class DocumentBuilderController extends Controller
{
    /** Batas file sumber poin jobdesk (KB). */
    private const SOURCE_MAX_KB = 15 * 1024;

    /** Kop jobdesk yang diisi di form maupun di editor. */
    private const JOBDESK_HEADER_RULES = [
        'document_number' => 'nullable|string|max:60',
        'revision' => 'nullable|string|max:20',
        'effective_date' => 'nullable|date',
        'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
    ];

    /** Nama kolom di pesan validasi form dan editor. */
    private const ATTRIBUTES = [
        'company' => 'badan usaha',
        'document_number' => 'nomor dokumen',
        'revision' => 'revisi',
        'effective_date' => 'tanggal berlaku',
        'logo' => 'logo',
        'is_leader' => 'level jabatan',
        'source' => 'file sumber',
        'approved_by' => 'nama penyetuju',
        'approved_by_title' => 'jabatan penyetuju',
        'acknowledged_by' => 'nama yang mengetahui',
        'acknowledged_by_title' => 'jabatan yang mengetahui',
    ];

    public function index(Request $request): View
    {
        $table = new DocumentDraftTable(
            $request,
            DocumentDraft::visibleTo($request->user())->with(['category', 'user']),
            DocumentCategory::ordered()->get(),
        );

        return view('document-builder.index', [
            'title' => 'Dokumen Builder',
            'active' => 'document-builder',
            'table' => $table,
            'drafts' => $table->rows(),
        ]);
    }

    /** Pilih kategori dokumen yang mau disusun. */
    public function create(Request $request): View
    {
        return view('document-builder.create', [
            'title' => 'Buat Dokumen',
            'active' => 'document-builder',
            'categories' => DocumentCategory::active()->ordered()->get(),
            'processes' => $this->requestProcesses($request),
        ]);
    }

    /** Form bertahap untuk kategori terpilih; ?permintaan={item} mengisi form dari Permintaan Dokumen. */
    public function form(Request $request, DocumentCategory $category): View|RedirectResponse
    {
        abort_unless($category->is_active, 404);

        if ($request->filled('permintaan')) {
            $process = $this->sourceProcess($request, $category, $request->integer('permintaan'));

            if ($draft = $this->openableDraft($request, $process)) {
                return to_route('document-builder.edit', $draft)->with('info', 'Item permintaan ini sudah punya draf.');
            }

            // Draf item ini ada tapi milik pengguna lain, jadi tidak bisa dibuka (403): PIC menyusun versinya sendiri.
            if ($process->builderDraft) {
                session()->flash('info', 'Draf item ini dibuat pengguna lain dan hanya bisa dibuka pembuatnya. Silakan susun draf Anda sendiri.');
            }

            $badanUsaha = $process->badan_usaha !== '-' ? $process->badan_usaha : null;

            return $this->formView($request, $category, null, DocumentDraft::prefillFrom($process, DocumentBuilderTemplates::for($category)), $badanUsaha, $process);
        }

        $user = $request->user()->loadMissing(['area', 'divisi']);

        // Jobdesk hampir selalu untuk divisi lain, jadi divisi penyusunnya tidak diisikan.
        return $this->formView($request, $category, null, [
            'department' => DocumentBuilderTemplates::isJobdesk(DocumentBuilderTemplates::for($category)) ? null : $user->divisi?->name,
        ], $user->area?->name);
    }

    public function store(Request $request, DocumentCategory $category): RedirectResponse
    {
        abort_unless($category->is_active, 404);

        $process = $request->filled('permintaan') ? $this->sourceProcess($request, $category, $request->integer('permintaan')) : null;
        if ($draft = $this->openableDraft($request, $process)) {
            return to_route('document-builder.edit', $draft)->with('info', 'Item permintaan ini sudah punya draf.');
        }

        $template = DocumentBuilderTemplates::for($category);
        $attachment = $this->sourceAttachment($request, $template, $process);
        $validated = $this->validateAnswers($request, $template, $attachment);
        $jobdesk = DocumentBuilderTemplates::isJobdesk($template);

        $draft = DocumentDraft::create([
            'document_category_id' => $category->id,
            'user_id' => $request->user()->getKey(),
            'od_document_id' => $process?->id,
            'title' => $validated['answers']['title'],
            'department' => $validated['answers']['department'] ?? null,
            'company' => $validated['company'] ?? null,
            'is_leader' => (bool) ($validated['is_leader'] ?? false),
            'answers' => $validated['answers'],
            'content' => [
                ...DocumentBuilderContent::blank($template['sections']),
                ...($jobdesk ? $this->jobdeskIdentity($template, $validated['answers']) : []),
            ],
            ...$this->sourceColumns($request, $template, $attachment),
            // Kop dibawa dari jobdesk terakhir badan usaha yang sama; logo yang diunggah di form menang.
            ...($jobdesk ? DocumentDraft::letterheadFor($category, $validated['company'] ?? null) : []),
            ...($jobdesk ? $this->jobdeskHeader($validated) : []),
        ]);

        return $this->startCompose($draft, $request->input('mode') === 'ai');
    }

    /** Ubah jawaban form lalu susun ulang isi draf dengan AI. */
    public function answers(Request $request, DocumentDraft $draft): View
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing(['category', 'odDocument.documentRequest', 'odDocument.attachments']);

        return $this->formView($request, $draft->category, $draft, $draft->formAnswers(), $draft->company);
    }

    public function recompose(Request $request, DocumentDraft $draft): RedirectResponse
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing(['category', 'odDocument']);

        $template = $draft->template();
        $attachment = $this->sourceAttachment($request, $template, $draft->odDocument);
        $validated = $this->validateAnswers($request, $template, $attachment, $draft);
        $previousSource = $draft->source_path;
        $jobdesk = DocumentBuilderTemplates::isJobdesk($template);

        $draft->update([
            'title' => $validated['answers']['title'],
            'department' => $validated['answers']['department'] ?? null,
            'company' => $validated['company'] ?? null,
            'answers' => $this->mergeAnswers($draft->answers ?? [], $validated['answers'], $template),
            ...(isset($validated['is_leader']) ? ['is_leader' => (bool) $validated['is_leader']] : []),
            ...$this->sourceColumns($request, $template, $attachment, $draft),
            ...($jobdesk ? [
                'content' => [...$draft->content ?? [], ...$this->jobdeskIdentity($template, $validated['answers'])],
                ...$draft->missingLetterhead($validated['company'] ?? null),
                ...$this->jobdeskHeader($validated),
            ] : []),
        ]);
        if ($previousSource !== $draft->source_path) {
            DocumentDraft::deleteUploadedSource($previousSource);
        }

        if ($request->input('mode') !== 'ai') {
            return to_route('document-builder.edit', $draft)->with('success', 'Jawaban disimpan.');
        }

        return $this->startCompose($draft, true);
    }

    /** Halaman tunggu selama AI menyusun isi draf. */
    public function progress(Request $request, DocumentDraft $draft): View|RedirectResponse
    {
        $this->authorizeDraft($request, $draft);

        // Penyusunan yang sudah selesai tidak perlu ditunggu lagi: halaman proses langsung memberi editor,
        // termasuk untuk draf yang isinya sudah ada tapi belum pernah dipolling.
        if ($this->composeStatus($draft)['status'] === 'done') {
            return to_route('document-builder.edit', $draft);
        }

        return view('document-builder.progress', [
            'title' => 'Menyusun Dokumen',
            'active' => 'document-builder',
            'draft' => $draft->loadMissing('category'),
        ]);
    }

    public function aiStatus(Request $request, DocumentDraft $draft): JsonResponse
    {
        $this->authorizeDraft($request, $draft);

        // Status hanya dibaca, tidak pernah mengubah draf: token dibersihkan oleh GenerateDocumentDraft saat isinya
        // tersimpan, jadi poll kedua atas penyusunan yang berhasil tetap melaporkan "done".
        $status = $this->composeStatus($draft);

        return response()->json(['status' => $status['status'], 'message' => $status['message']], $status['http']);
    }

    /** Pratinjau dokumen. Editor jobdesk sudah berupa kertas A4 sekaligus halaman cetaknya, jadi jobdesk dibuka di sana. */
    public function show(Request $request, DocumentDraft $draft): View|RedirectResponse
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing(['category', 'user', 'odDocument.documentRequest']);

        if (DocumentBuilderTemplates::isJobdesk($draft->template())) {
            return to_route('document-builder.edit', $draft);
        }

        return view('document-builder.show', [
            'title' => $draft->title,
            'active' => 'document-builder',
            'draft' => $draft,
            'template' => $draft->template(),
            'content' => $draft->sections(),
            'identity' => DocumentDraftWord::identity($draft),
        ]);
    }

    public function edit(Request $request, DocumentDraft $draft): View
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing(['category', 'odDocument.documentRequest']);

        if (DocumentBuilderTemplates::isJobdesk($draft->template())) {
            return view('document-builder.jobdesk-editor', [
                'title' => 'Edit '.$draft->title,
                'active' => 'document-builder',
                'draft' => $draft,
                'jd' => JobDescription::from($this->withOldInput($request, $this->withRawPoints($draft))),
            ]);
        }

        return view('document-builder.edit', [
            'title' => 'Edit '.$draft->title,
            'active' => 'document-builder',
            'draft' => $draft,
            'template' => $draft->template(),
            'content' => $draft->sections(),
        ]);
    }

    /** Simpan isi draf; after=show lanjut ke pratinjau, after=word langsung mengunduh Word (halaman editor tetap terbuka). */
    public function update(Request $request, DocumentDraft $draft): RedirectResponse|BinaryFileResponse
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing('category');
        $template = $draft->template();

        if ($this->isStaleEditor($request, $draft)) {
            return to_route('document-builder.edit', $draft)->withInput($request->except('logo'))
                ->with('error', 'Belum disimpan: dokumen ini sudah diubah di tab lain atau oleh orang lain setelah halaman ini dibuka. Suntingan Anda masih tampil di bawah. Klik Simpan lagi untuk menimpa versi terbaru, atau muat ulang halaman untuk memakainya.');
        }

        $validated = $request->validate([
            'edit_token' => 'nullable|string|max:40',
            'title' => 'required|string|max:250',
            'department' => 'nullable|string|max:150',
            'company' => 'nullable|string|max:150',
            'document_number' => 'nullable|string|max:60',
            'revision' => 'nullable|string|max:20',
            'effective_date' => 'nullable|date',
            'approved_by' => 'nullable|string|max:150',
            'content' => 'nullable|array',
            ...(DocumentBuilderTemplates::hasLeaderSections($template) ? ['is_leader' => 'required|boolean'] : []),
            ...(DocumentBuilderTemplates::isJobdesk($template) ? [
                'approved_by_title' => 'nullable|string|max:150',
                'acknowledged_by' => 'nullable|string|max:150',
                'acknowledged_by_title' => 'nullable|string|max:150',
                'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
                'remove_logo' => 'nullable|boolean',
            ] : []),
        ], [], self::ATTRIBUTES);

        // Satu file logo bisa dipakai beberapa draf (dibawa per badan usaha), jadi mengganti atau menghapusnya hanya
        // mengubah kolom draf ini.
        $logo = match (true) {
            isset($validated['logo']) => ['logo_path' => $this->storeLogo($validated['logo'])],
            ! empty($validated['remove_logo']) => ['logo_path' => null],
            default => [],
        };

        // Isi semua bagian disimpan, termasuk Wewenang saat level Staff, supaya poinnya kembali bila level diganti.
        // Bagian draf lama yang tidak ada lagi di template (mis. KPI jobdesk) tetap tersimpan.
        $draft->update([
            ...collect($validated)->except(['content', 'logo', 'remove_logo'])->all(),
            ...$logo,
            'content' => [
                ...$draft->content ?? [],
                ...DocumentBuilderContent::normalize($template['sections'], $validated['content'] ?? []),
            ],
        ]);

        return match ($request->input('after')) {
            'show' => to_route('document-builder.show', $draft)->with('success', 'Dokumen disimpan.'),
            'word' => $this->word($request, $draft),
            default => back()->with('success', 'Dokumen disimpan.'),
        };
    }

    public function word(Request $request, DocumentDraft $draft): BinaryFileResponse
    {
        $this->authorizeDraft($request, $draft);
        $draft->loadMissing('category');

        $path = tempnam(sys_get_temp_dir(), 'docx');
        DocumentDraftWord::save($draft, $path);

        return response()->download($path, $draft->fileBaseName().'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    public function destroy(Request $request, DocumentDraft $draft): RedirectResponse
    {
        $this->authorizeDraft($request, $draft);

        $draft->delete();

        return to_route('document-builder.index')->with('success', 'Dokumen dihapus.');
    }

    private function formView(Request $request, DocumentCategory $category, ?DocumentDraft $draft, array $answers, ?string $company, ?OdDocument $source = null): View
    {
        $template = DocumentBuilderTemplates::for($category);
        $source ??= $draft?->odDocument;
        $jobdesk = DocumentBuilderTemplates::isJobdesk($template);

        return view($jobdesk ? 'document-builder.jobdesk-form' : 'document-builder.form', [
            'title' => ($draft ? 'Susun Ulang ' : 'Buat ').$category->name,
            'active' => 'document-builder',
            'category' => $category,
            'draft' => $draft,
            'source' => $source,
            'template' => $template,
            'answers' => $answers,
            'company' => $company,
            'aiReady' => AiSettings::isConfigured(),
            ...($jobdesk ? [
                'sourceQuestion' => DocumentBuilderTemplates::sourceQuestion($template),
                'attachment' => $this->attachmentOffer($request, $template, $source, $draft),
            ] : []),
        ]);
    }

    /**
     * Lampiran permintaan yang ditawarkan sebagai file sumber (Word, PDF, atau TXT; utamakan template yang diisi
     * pemohon), selama draf belum punya file sumber dan user ini boleh menangani permintaannya.
     */
    private function attachmentOffer(Request $request, array $template, ?OdDocument $process, ?DocumentDraft $draft): ?OdDocumentAttachment
    {
        if (! DocumentBuilderTemplates::sourceQuestion($template) || $draft?->source_path || ! $process?->canBeEditedBy($request->user())) {
            return null;
        }

        return $process->attachments
            ->filter(fn (OdDocumentAttachment $attachment) => $attachment->isBuilderSource())
            ->sortBy(fn (OdDocumentAttachment $attachment) => $attachment->kind === OdDocumentAttachment::KIND_TEMPLATE ? 0 : 1)
            ->first();
    }

    /**
     * Lampiran permintaan yang dipilih sebagai file sumber. Hanya dari item permintaan draf ini dan hanya oleh user yang
     * boleh menangani item itu.
     */
    private function sourceAttachment(Request $request, array $template, ?OdDocument $process): ?OdDocumentAttachment
    {
        if (! DocumentBuilderTemplates::sourceQuestion($template) || ! $request->filled('use_attachment')) {
            return null;
        }

        throw_unless($process?->canBeEditedBy($request->user()), AuthorizationException::class);

        $attachment = $process->attachments()->whereKey($request->integer('use_attachment'))->first();

        if (! $attachment?->isBuilderSource()) {
            throw ValidationException::withMessages(['use_attachment' => 'Lampiran ini tidak bisa dipakai sebagai file sumber.']);
        }

        return $attachment;
    }

    /**
     * Kolom file sumber dari kiriman form: unggahan baru menggantikan semuanya, lalu lampiran permintaan, lalu berhenti
     * memakai file yang tersimpan. Tanpa langkah sumber di template, file sumber tidak disentuh.
     *
     * @return array{source_path?: string|null, source_name?: string|null}
     */
    private function sourceColumns(Request $request, array $template, ?OdDocumentAttachment $attachment, ?DocumentDraft $draft = null): array
    {
        if (! DocumentBuilderTemplates::sourceQuestion($template)) {
            return [];
        }

        if ($file = $request->file('source')) {
            return [
                'source_path' => $file->storeAs(DocumentDraft::SOURCE_DIRECTORY, Str::uuid().'.'.strtolower($file->getClientOriginalExtension())),
                'source_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            ];
        }

        if ($attachment) {
            return ['source_path' => $attachment->path, 'source_name' => $attachment->name];
        }

        return $draft?->source_path && $request->boolean('remove_source') ? ['source_path' => null, 'source_name' => null] : [];
    }

    /**
     * Nomor, revisi, tanggal berlaku, dan logo dari form jobdesk. Hanya kolom yang dikirim yang diubah.
     *
     * @return array<string, mixed>
     */
    private function jobdeskHeader(array $validated): array
    {
        return [
            ...Arr::only($validated, ['document_number', 'revision', 'effective_date']),
            ...(isset($validated['logo']) ? ['logo_path' => $this->storeLogo($validated['logo'])] : []),
        ];
    }

    /**
     * Atasan dan Bawahan Langsung dari form untuk isi draf, supaya langsung tampil di kertas walau diisi manual. Hanya
     * yang langkahnya ada di form.
     *
     * @return array<string, string>
     */
    private function jobdeskIdentity(array $template, array $answers): array
    {
        return collect(JobDescription::IDENTITY)
            ->intersect(array_column($template['questions'], 'key'))
            ->mapWithKeys(fn (string $key) => [$key => $answers[$key] ?? ''])
            ->all();
    }

    private function storeLogo(UploadedFile $logo): string
    {
        return $logo->storeAs(DocumentDraft::LOGO_DIRECTORY, Str::uuid().'.'.$logo->extension());
    }

    /**
     * Draf dengan isi kiriman editor jobdesk yang gagal validasi (tidak disimpan), supaya suntingan di kertas tidak
     * hilang. File logo tidak bisa dibawa ulang browser, jadi hanya "Hapus logo" yang ikut.
     */
    private function withOldInput(Request $request, DocumentDraft $draft): DocumentDraft
    {
        $old = $request->old();
        if ($old === []) {
            return $draft;
        }

        $draft->forceFill(Arr::only($old, ['title', 'department', 'company', 'document_number', 'revision', 'approved_by', 'approved_by_title', 'acknowledged_by', 'acknowledged_by_title']));
        $draft->content = DocumentBuilderContent::normalize($draft->template()['sections'], $old['content'] ?? []);
        $draft->is_leader = (bool) ($old['is_leader'] ?? $draft->is_leader);

        $date = (string) ($old['effective_date'] ?? '');
        if ($date === '' || strtotime($date) !== false) {
            $draft->effective_date = $date === '' ? null : $date;
        }
        if (! empty($old['remove_logo'])) {
            $draft->logo_path = null;
        }

        return $draft;
    }

    /**
     * Isi manual jobdesk, termasuk setelah AI gagal, dimulai dari poin yang sudah ditempel di form, bukan dari kosong.
     * Belum disimpan sampai pengguna menekan Simpan.
     */
    private function withRawPoints(DocumentDraft $draft): DocumentDraft
    {
        $raw = $draft->answers['raw_points'] ?? null;

        if (filled($raw) && ! $draft->hasContent()) {
            $points = DocumentBuilderContent::normalize([['key' => 'responsibilities', 'type' => 'list']], ['responsibilities' => $raw]);
            $draft->content = [...$draft->content ?? [], ...$points];
        }

        return $draft;
    }

    /**
     * Halaman editor ini dibuka sebelum simpanan terakhir dari halaman lain (tab lain, orang lain, atau AI), jadi
     * menyimpannya akan menimpa isi yang lebih baru. Simpan berulang dari halaman yang sama tidak termasuk.
     */
    private function isStaleEditor(Request $request, DocumentDraft $draft): bool
    {
        return $request->has('edit_token')
            && ! in_array((string) $draft->edit_token, [(string) $request->input('opened_token'), (string) $request->input('edit_token')], true);
    }

    /**
     * Item Permintaan Dokumen yang masih berjalan dan bisa disusun user ini (Staff: yang PIC-nya dia, Leader: semua).
     *
     * @return Collection<int, OdDocument>
     */
    private function requestProcesses(Request $request): Collection
    {
        return OdDocument::query()
            ->whereNotNull('document_request_id')
            ->visibleTo($request->user())
            ->whereHas('status', fn (Builder $q) => $q->where('type', OdDocumentStatus::TYPE_OPEN))
            ->whereHas('category', fn (Builder $q) => $q->where('is_active', true))
            ->with(['documentRequest', 'category', 'builderDraft'])
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /** Item permintaan sumber draf: harus dari permintaan, berkategori sama, dan boleh ditangani user ini. */
    private function sourceProcess(Request $request, DocumentCategory $category, int $id): OdDocument
    {
        $process = OdDocument::with(['documentRequest', 'builderDraft', 'attachments'])->whereNotNull('document_request_id')->findOrFail($id);

        abort_unless($process->jenis === $category->code, 404);
        throw_unless($process->canBeEditedBy($request->user()), AuthorizationException::class);

        return $process;
    }

    /**
     * Draf terbaru satu item permintaan yang boleh dibuka user ini. Draf buatan pengguna lain tidak pernah ditawarkan
     * sebagai tautan karena halaman draf hanya untuk pembuatnya (DocumentDraft::canBeManagedBy). Satu item boleh punya
     * lebih dari satu draf (od_document_id tanpa unique), jadi PIC yang itemnya didrafkan orang lain bisa menyusun
     * versinya sendiri.
     */
    private function openableDraft(Request $request, ?OdDocument $process): ?DocumentDraft
    {
        $draft = $process?->builderDraft;

        return $draft && $draft->canBeManagedBy($request->user()) ? $draft : null;
    }

    /**
     * @return array{answers: array<string, string>, company?: string|null, is_leader?: bool|string}
     */
    private function validateAnswers(Request $request, array $template, ?OdDocumentAttachment $attachment = null, ?DocumentDraft $draft = null): array
    {
        $rules = ['company' => 'nullable|string|max:150', 'mode' => 'required|in:ai,manual'];
        $attributes = self::ATTRIBUTES;
        $messages = [];

        $sourceKey = DocumentBuilderTemplates::sourceQuestion($template);
        if ($sourceKey) {
            $rules['source'] = ['nullable', 'file', 'extensions:'.implode(',', DocumentDraft::SOURCE_EXTENSIONS), 'max:'.self::SOURCE_MAX_KB];
            $rules['remove_source'] = ['nullable', 'boolean'];
            $messages["answers.{$sourceKey}.required"] = 'Tempel :attribute atau unggah filenya.';
        }
        if (DocumentBuilderTemplates::hasLeaderSections($template)) {
            $rules['is_leader'] = ['required', 'boolean'];
        }
        if (DocumentBuilderTemplates::isJobdesk($template)) {
            $rules += self::JOBDESK_HEADER_RULES;
        }

        // Langkah sumber juga terjawab oleh file: unggahan baru, lampiran permintaan, atau file yang masih dipakai.
        $hasFile = $sourceKey && ($request->hasFile('source') || $attachment || ($draft?->source_path && ! $request->boolean('remove_source')));

        foreach ($template['questions'] as $question) {
            // Isi manual cukup dengan judul; AI butuh semua jawaban wajib.
            $isRequired = $question['key'] === 'title'
                || ($question['required'] && $request->input('mode') === 'ai' && ! ($question['key'] === $sourceKey && $hasFile));
            $rules['answers.'.$question['key']] = [$isRequired ? 'required' : 'nullable', 'string', 'max:'.DocumentBuilderTemplates::answerMax($question['key'])];
            $attributes['answers.'.$question['key']] = Str::lower($question['label']);
        }

        $validated = $request->validate($rules, $messages, $attributes);

        $validated['answers'] = collect($validated['answers'] ?? [])
            ->map(fn ($answer) => trim((string) $answer))
            ->filter(fn ($answer) => $answer !== '')
            ->all();

        return $validated;
    }

    /**
     * Gabungkan jawaban hasil validasi dengan jawaban yang tersimpan. Kunci milik template sekarang selalu ikut
     * kiriman form (jadi jawaban yang dikosongkan benar-benar hilang), sedangkan jawaban dari langkah yang sudah
     * dihapus atau diganti namanya OD Leader dipertahankan supaya tidak ikut terhapus saat menyusun ulang.
     *
     * @param  array<string, string>  $existing
     * @param  array<string, string>  $answers
     * @param  array{questions: list<array{key: string}>}  $template
     * @return array<string, string>
     */
    private function mergeAnswers(array $existing, array $answers, array $template): array
    {
        return array_merge(array_diff_key($existing, array_flip(array_column($template['questions'], 'key'))), $answers);
    }

    /** Jalankan AI di antrean (bila diminta dan tersedia), atau langsung ke editor untuk diisi manual. */
    private function startCompose(DocumentDraft $draft, bool $useAi): RedirectResponse
    {
        if (! $useAi) {
            return to_route('document-builder.edit', $draft)->with('success', 'Draf dibuat. Silakan isi setiap bagian.');
        }

        if (! AiSettings::isConfigured()) {
            return to_route('document-builder.edit', $draft)->with('error', 'AI belum diatur di Pengaturan AI. Silakan isi dokumen secara manual.');
        }

        $token = AiTask::newToken();
        $draft->update(['ai_token' => $token]);
        GenerateDocumentDraft::dispatch($token, $draft->id);

        return to_route('document-builder.progress', $draft);
    }

    /**
     * Status penyusunan AI satu draf, untuk halaman proses maupun polling-nya.
     *
     * Token draf hanyalah penunjuk hasil di cache. Hasil yang tidak ada lagi di cache — tokennya dibersihkan job saat
     * selesai, atau catatannya kedaluwarsa — tidak serta-merta kegagalan: isi draf yang sudah tersusun membuktikan
     * penyusunannya berhasil.
     *
     * @return array{status: string, message: string|null, http: int}
     */
    private function composeStatus(DocumentDraft $draft): array
    {
        $draft->loadMissing('category');
        $status = $draft->ai_token ? AiTask::status($draft->ai_token) : null;

        if ($status) {
            return ['status' => $status['status'], 'message' => $status['message'] ?? null, 'http' => 200];
        }

        if (! $draft->ai_token || $draft->hasContent()) {
            return ['status' => 'done', 'message' => null, 'http' => 200];
        }

        return [
            'status' => 'failed',
            'message' => 'Proses AI tidak ditemukan atau sudah kedaluwarsa. Silakan susun ulang.',
            'http' => 404,
        ];
    }

    private function authorizeDraft(Request $request, DocumentDraft $draft): void
    {
        throw_unless($draft->canBeManagedBy($request->user()), AuthorizationException::class);
    }
}
