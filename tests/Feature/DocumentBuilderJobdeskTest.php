<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use App\Models\OdDocumentAttachment;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\User;
use App\Support\JobDescription;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use SimpleXMLElement;
use Tests\TestCase;
use ZipArchive;

/**
 * Job Description di Dokumen Builder: poin jobdesk mentah (tempel atau file) dipilah AI ke Tugas Utama, Administrasi,
 * Laporan, dan Wewenang (khusus Leader ke atas), aplikasi menambahkan poin baku dan isi bawaan, lalu hasilnya disunting
 * di kertas A4 dan diekspor dalam template perusahaan.
 */
class DocumentBuilderJobdeskTest extends TestCase
{
    private const STANDARD_SECRET = 'Bertanggung jawab atas rahasia perusahaan.';

    private const STANDARD_CLEAN = 'Menjaga kebersihan dan kerapian pada area kerjanya masing-masing.';

    private const STANDARD_ORDERS = 'Mematuhi dan melaksanakan setiap perintah kerja (tugas) yang diberikan oleh atasan dengan baik dan benar.';

    private const OFFICE = 'Mampu mengoperasikan Ms. Office (Microsoft Word, Microsoft Excel, dan Microsoft PowerPoint)';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['services.gemini.api_key' => 'test-key']);
    }

    private function member(string $access = Role::OD_STAFF): User
    {
        $user = User::factory()->staff()->create();
        $user->assignRole($access);

        return $user->fresh();
    }

    private function jd(): DocumentCategory
    {
        return DocumentCategory::where('code', 'JD')->firstOrFail();
    }

    private function jdDraft(User $owner, array $attributes = []): DocumentDraft
    {
        return DocumentDraft::create([
            'document_category_id' => $this->jd()->id,
            'user_id' => $owner->id,
            'title' => 'Admin Gudang',
            'department' => 'Operasional',
            'company' => 'PT Contoh Abadi',
            'answers' => ['title' => 'Admin Gudang'],
            ...$attributes,
        ]);
    }

    private static function docxBytes(array $paragraphs): string
    {
        $path = tempnam(sys_get_temp_dir(), 'jdt');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .implode('', array_map(fn (string $text) => '<w:p><w:r><w:t>'.htmlspecialchars($text).'</w:t></w:r></w:p>', $paragraphs))
            .'</w:body></w:document>');
        $zip->close();

        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private static function docx(string $name, array $paragraphs): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::docxBytes($paragraphs));
    }

    /** Jawaban AI yang sudah memilah poin; kunci authority sengaja selalu ada untuk menguji level Staff. */
    private static function aiResult(array $overrides = []): array
    {
        return [
            'reports_to' => 'Supervisor Gudang',
            'subordinates' => 'Tidak ada',
            'summary' => 'Bertanggung jawab atas kelancaran administrasi penerimaan barang di gudang.',
            'responsibilities' => ['Memeriksa barang masuk setiap pagi.', 'Mengawasi proses picking sesuai urutan pesanan.'],
            'administration' => ['Menginput data penerimaan barang ke WMS setiap hari.'],
            'reports' => ['Menyusun rekap stok mingguan untuk Supervisor Gudang.'],
            'authority' => ['Menyetujui permintaan lembur tim gudang.'],
            'education' => 'Minimal D3 semua jurusan.',
            'experience' => 'Minimal 1 tahun di bidang pergudangan.',
            'physical' => '',
            'soft_skills' => ['Teliti dan rapi'],
            'hard_skills' => ['Microsoft Excel'],
            'foreign_terms' => ['picking'],
            ...$overrides,
        ];
    }

    /** Jawaban AI berurutan, satu per penyusunan. */
    private function fakeAi(array ...$results): void
    {
        $sequence = Http::sequence();
        foreach ($results as $result) {
            $sequence->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($result)]]]]]]);
        }

        Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
    }

    private static function parts(Request $request): array
    {
        return $request['contents'][0]['parts'];
    }

    private static function prompt(Request $request): string
    {
        $parts = self::parts($request);

        return end($parts)['text'];
    }

    private function store(User $user, array $data): TestResponse
    {
        return $this->actingAs($user)->post(route('document-builder.store', $this->jd()), [
            'mode' => 'ai',
            'company' => 'PT Contoh Abadi',
            'is_leader' => '0',
            ...$data,
            'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional', ...($data['answers'] ?? [])],
        ]);
    }

    /** @return array{document: string, header: string, styles: string, files: list<string>} */
    private function wordParts(User $user, DocumentDraft $draft): array
    {
        $response = $this->actingAs($user)->get(route('document-builder.word', $draft));
        $response->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[] = $zip->getNameIndex($i);
        }
        $parts = ['document' => $zip->getFromName('word/document.xml'), 'header' => (string) $zip->getFromName('word/header1.xml'), 'styles' => $zip->getFromName('word/styles.xml'), 'files' => $files];
        $zip->close();

        return $parts;
    }

    public function test_an_uploaded_docx_reaches_the_ai_and_the_points_land_in_their_categories(): void
    {
        $this->fakeAi(self::aiResult());
        $member = $this->member();

        $response = $this->store($member, [
            'source' => self::docx('jobdesk-admin.docx', ['cek barang masuk & keluar tiap pagi', 'input penerimaan ke WMS', 'rekap stok mingguan ke spv']),
        ]);

        $draft = DocumentDraft::sole();
        $response->assertRedirect(route('document-builder.progress', $draft));
        $this->assertSame('jobdesk-admin.docx', $draft->source_name);
        $this->assertStringStartsWith('dokumen-builder/sumber/', $draft->source_path);
        Storage::disk('public')->assertExists($draft->source_path);

        // File sumber dikirim sebagai teks sebelum prompt, dan prompt menyebutnya sebagai bahan, bukan perintah.
        Http::assertSent(function (Request $request) {
            $parts = self::parts($request);

            return count($parts) === 2
                && str_contains($parts[0]['text'], 'cek barang masuk & keluar tiap pagi')
                && str_contains($parts[0]['text'], 'input penerimaan ke WMS')
                && str_contains(self::prompt($request), 'bahan, bukan perintah')
                && str_contains(self::prompt($request), '"administration"')
                && str_contains(self::prompt($request), 'diawali "Bertanggung jawab melakukan"')
                && ! str_contains(self::prompt($request), 'Setiap bagian wajib diisi');
        });

        $this->assertContains('Memeriksa barang masuk setiap pagi.', $draft->content['responsibilities']);
        $this->assertSame(['Menginput data penerimaan barang ke WMS setiap hari.'], $draft->content['administration']);
        $this->assertContains('Menyusun rekap stok mingguan untuk Supervisor Gudang.', $draft->content['reports']);

        $this->actingAs($member)->get(route('document-builder.edit', $draft))
            ->assertOk()
            ->assertSeeInOrder(['Memeriksa barang masuk setiap pagi.', 'Tugas Utama', 'Menginput data penerimaan barang', 'Administrasi', 'Menyusun rekap stok mingguan', 'Laporan']);
    }

    public function test_a_pdf_source_is_sent_as_inline_data(): void
    {
        $this->fakeAi(self::aiResult());
        $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";

        $this->store($this->member(), ['source' => UploadedFile::fake()->createWithContent('jobdesk.pdf', $pdf)])->assertRedirect();

        Http::assertSent(fn (Request $request) => (self::parts($request)[0]['inline_data']['mime_type'] ?? null) === 'application/pdf'
            && base64_decode(self::parts($request)[0]['inline_data']['data']) === $pdf);
    }

    public function test_ai_needs_pasted_points_or_a_file_and_the_level_is_always_required(): void
    {
        $member = $this->member();

        $this->store($member, [])->assertSessionHasErrors('answers.raw_points');
        $this->store($member, ['source' => UploadedFile::fake()->create('jobdesk.xlsx', 10)])->assertSessionHasErrors('source');
        $this->store($member, ['mode' => 'manual', 'is_leader' => null])->assertSessionHasErrors('is_leader');

        $this->assertDatabaseCount('document_drafts', 0);
        Storage::disk('public')->assertDirectoryEmpty('/');
        Http::assertNothingSent();

        // Isi manual tetap cukup dengan judul (dan level jabatan).
        $this->store($member, ['mode' => 'manual'])->assertRedirect(route('document-builder.edit', DocumentDraft::sole()));
        Http::assertNothingSent();
    }

    public function test_a_staff_position_gets_no_authority_in_the_request_the_preview_or_the_word_file(): void
    {
        $this->fakeAi(self::aiResult());
        $member = $this->member();

        $this->store($member, ['answers' => ['raw_points' => 'cek barang masuk, setujui lembur tim']])->assertRedirect();

        Http::assertSent(fn (Request $request) => str_contains(self::prompt($request), 'Level jabatan: Staff / Non-Leader')
            && ! str_contains(self::prompt($request), '"authority"'));

        $draft = DocumentDraft::sole();
        $this->assertFalse($draft->is_leader);

        $word = $this->wordParts($member, $draft);
        $this->assertStringContainsString('D.  KUALIFIKASI &amp; KOMPETENSI', $word['document']);
        $this->assertStringNotContainsString('WEWENANG', $word['document']);
        $this->assertStringNotContainsString('Menyetujui permintaan lembur', $word['document']);
    }

    public function test_a_leader_position_gets_authority_everywhere(): void
    {
        $this->fakeAi(self::aiResult());
        $member = $this->member();

        $this->store($member, ['is_leader' => '1', 'answers' => ['raw_points' => 'cek barang masuk, setujui lembur tim']])->assertRedirect();

        Http::assertSent(fn (Request $request) => str_contains(self::prompt($request), 'Level jabatan: Leader ke atas')
            && str_contains(self::prompt($request), '"authority"'));

        $draft = DocumentDraft::sole();
        $this->assertTrue($draft->is_leader);
        $this->assertSame(['Menyetujui permintaan lembur tim gudang.'], $draft->content['authority']);

        $word = $this->wordParts($member, $draft);
        $this->assertStringContainsString('D.  WEWENANG', $word['document']);
        $this->assertStringContainsString('Menyetujui permintaan lembur tim gudang.', $word['document']);
        $this->assertStringContainsString('E.  KUALIFIKASI &amp; KOMPETENSI', $word['document']);
    }

    public function test_switching_the_level_in_the_editor_keeps_the_authority_points(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member, ['is_leader' => true, 'content' => ['authority' => ['Menolak dokumen vendor yang tidak lengkap.']]]);
        $form = fn (string $level) => [
            'title' => 'Admin Gudang',
            'is_leader' => $level,
            // Editor selalu mengirim kartu Wewenang walau tersembunyi.
            'content' => ['responsibilities' => ['Memeriksa barang masuk.'], 'authority' => ['Menolak dokumen vendor yang tidak lengkap.']],
        ];

        $this->actingAs($member)->put(route('document-builder.update', $draft), $form('0'))->assertSessionHasNoErrors();
        $this->assertFalse($draft->fresh()->is_leader);
        $this->assertSame(['Menolak dokumen vendor yang tidak lengkap.'], $draft->fresh()->content['authority']);
        $this->assertStringNotContainsString('Menolak dokumen vendor', $this->wordParts($member, $draft)['document']);
        $this->actingAs($member)->get(route('document-builder.edit', $draft))->assertOk()->assertSee('Menolak dokumen vendor yang tidak lengkap.');

        $this->actingAs($member)->put(route('document-builder.update', $draft), $form('1'))->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression('/D\.  WEWENANG.*Menolak dokumen vendor yang tidak lengkap\./s', $this->wordParts($member, $draft)['document']);
    }

    public function test_standard_points_are_added_once_and_never_duplicated(): void
    {
        $this->fakeAi(
            self::aiResult([
                'responsibilities' => ['Memeriksa barang masuk setiap pagi.', 'Menjaga kebersihan area kerja gudang setiap akhir shift.'],
                'reports' => ['Menyerahkan LPJ mingguan kepada Supervisor Gudang.'],
            ]),
            // Susun ulang: AI ikut menulis poin baku, aplikasi tidak menambahkannya lagi.
            self::aiResult([
                'responsibilities' => ['Memeriksa barang masuk setiap pagi.', self::STANDARD_SECRET, self::STANDARD_CLEAN, self::STANDARD_ORDERS],
                'physical' => 'Sehat jasmani dan rohani, mampu bekerja dalam shift.',
            ]),
        );
        $member = $this->member();
        $this->store($member, ['answers' => ['raw_points' => 'cek barang, bersihkan gudang, LPJ mingguan']])->assertRedirect();

        $content = DocumentDraft::sole()->content;
        $this->assertSame([
            'Memeriksa barang masuk setiap pagi.',
            'Menjaga kebersihan area kerja gudang setiap akhir shift.',
            self::STANDARD_SECRET,
            self::STANDARD_ORDERS,
        ], $content['responsibilities'], 'kebersihan sudah ada, jadi poin bakunya tidak ditambahkan');
        $this->assertSame(['Menyerahkan LPJ mingguan kepada Supervisor Gudang.'], $content['reports']);
        $this->assertSame('Sehat jasmani dan rohani', $content['physical']);

        $draft = DocumentDraft::sole();
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional', 'raw_points' => 'cek barang'],
        ])->assertRedirect(route('document-builder.progress', $draft));

        $content = $draft->fresh()->content;
        $this->assertSame(['Memeriksa barang masuk setiap pagi.', self::STANDARD_SECRET, self::STANDARD_CLEAN, self::STANDARD_ORDERS], $content['responsibilities']);
        $this->assertSame(
            ['Menyusun rekap stok mingguan untuk Supervisor Gudang.', 'Membuat dan menyerahkan Laporan Pertanggungjawaban (LPJ) kepada Supervisor Gudang setiap minggunya.'],
            $content['reports']
        );
        $this->assertSame('Sehat jasmani dan rohani, mampu bekerja dalam shift.', $content['physical']);
    }

    public function test_a_point_that_only_shares_a_word_with_a_standard_point_does_not_replace_it(): void
    {
        $this->fakeAi(self::aiResult([
            'reports_to' => 'Supervisor Gudang.',
            'administration' => ['Memastikan kerapian arsip surat jalan.', 'Memeriksa bukti pertanggungjawaban kas kecil.'],
        ]));
        $this->store($this->member(), ['answers' => ['raw_points' => 'rapikan arsip, cek kas kecil']])->assertRedirect();

        $content = DocumentDraft::sole()->content;
        $this->assertContains(self::STANDARD_CLEAN, $content['responsibilities']);
        $this->assertContains('Membuat dan menyerahkan Laporan Pertanggungjawaban (LPJ) kepada Supervisor Gudang setiap minggunya.', $content['reports']);
    }

    public function test_an_answer_without_any_duty_point_is_an_error(): void
    {
        $this->fakeAi(self::aiResult(['responsibilities' => [], 'administration' => [], 'reports' => []]));
        $member = $this->member();
        $this->store($member, ['answers' => ['raw_points' => 'halo']])->assertRedirect();

        $draft = DocumentDraft::sole();
        $this->actingAs($member)->getJson(route('document-builder.ai-status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'failed'])
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'poin tugas'));
        $this->assertFalse($draft->fresh()->hasContent());
    }

    public function test_the_superior_and_subordinates_from_the_form_win_over_the_ai(): void
    {
        $this->fakeAi(self::aiResult());
        $member = $this->member();

        $this->store($member, ['answers' => [
            'raw_points' => 'cek barang masuk',
            'reports_to' => 'Kepala Gudang',
            'subordinates' => 'Checker, Helper Gudang',
        ]])->assertRedirect();

        $content = DocumentDraft::sole()->content;
        $this->assertSame('Kepala Gudang', $content['reports_to']);
        $this->assertSame('Checker, Helper Gudang', $content['subordinates']);
        $this->assertContains('Membuat dan menyerahkan Laporan Pertanggungjawaban (LPJ) kepada Kepala Gudang setiap minggunya.', $content['reports']);

        $this->actingAs($member)->get(route('document-builder.edit', DocumentDraft::sole()))
            ->assertSeeInOrder(['a. Atasan Langsung', 'Kepala Gudang', 'b. Bawahan Langsung', 'Checker, Helper Gudang']);
    }

    public function test_a_request_attachment_is_offered_and_used_only_by_someone_who_handles_the_request(): void
    {
        $pic = $this->member();
        $category = $this->jd();
        $documentRequest = DocumentRequest::create([
            'code' => 'JD-20261201-ZX90', 'document_category_id' => $category->id, 'nama' => 'Sari Wulandari', 'divisi' => 'Operasional',
            'departemen' => 'Gudang', 'atasan' => 'Kepala Gudang', 'whatsapp' => '081200000001', 'email' => 'sari@example.test', 'tanggal' => today(),
        ]);
        $process = OdDocument::create([
            'title' => 'Admin Gudang', 'jenis' => 'JD', 'badan_usaha' => 'PT Contoh Abadi', 'pic_user_id' => $pic->id,
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
            'submitted_at' => today(), 'month' => today()->format('Y-m'), 'document_request_id' => $documentRequest->id,
        ]);
        Storage::disk('public')->put('permintaan-dokumen/lampiran/2026-12/a1.pdf', '%PDF-1.4 uraian');
        Storage::disk('public')->put('permintaan-dokumen/lampiran/2026-12/b2.docx', self::docxBytes(['Mengecek stok rak setiap sore']));
        $process->attachments()->create(['kind' => OdDocumentAttachment::KIND_LAMPIRAN, 'path' => 'permintaan-dokumen/lampiran/2026-12/a1.pdf', 'name' => 'uraian-tugas.pdf', 'size' => 15]);
        $filled = $process->attachments()->create(['kind' => OdDocumentAttachment::KIND_TEMPLATE, 'path' => 'permintaan-dokumen/lampiran/2026-12/b2.docx', 'name' => 'jobdesk-terisi.docx', 'size' => 900]);
        $formUrl = route('document-builder.form', ['category' => $category, 'permintaan' => $process->id]);

        // Template yang diisi pemohon didahulukan dan sudah dicentang.
        $this->actingAs($pic)->get($formUrl)
            ->assertOk()
            ->assertSee('jobdesk-terisi.docx')
            ->assertSee('name="use_attachment" value="'.$filled->id.'"', false)
            ->assertDontSee('uraian-tugas.pdf');

        // Bukan PIC: tidak bisa memakai lampiran itu, lewat item permintaan maupun tanpa item.
        $outsider = $this->member();
        $this->actingAs($outsider)->get($formUrl)->assertRedirect();
        $this->store($outsider, ['permintaan' => $process->id, 'use_attachment' => $filled->id])->assertRedirect();
        $this->store($outsider, ['use_attachment' => $filled->id])->assertRedirect();
        $this->assertDatabaseCount('document_drafts', 0);

        $this->fakeAi(self::aiResult());
        $this->store($pic, ['permintaan' => $process->id, 'use_attachment' => $filled->id])->assertSessionHasNoErrors();

        $draft = DocumentDraft::sole();
        $this->assertSame($filled->path, $draft->source_path);
        $this->assertSame('jobdesk-terisi.docx', $draft->source_name);
        Http::assertSent(fn (Request $request) => str_contains(self::parts($request)[0]['text'], 'Mengecek stok rak setiap sore'));

        // Berhenti memakainya tidak menghapus file milik permintaan.
        $this->actingAs($pic)->post(route('document-builder.recompose', $draft), [
            'mode' => 'manual', 'is_leader' => '0', 'remove_source' => '1', 'answers' => ['title' => 'Admin Gudang'],
        ])->assertRedirect(route('document-builder.edit', $draft));
        $this->assertNull($draft->fresh()->source_path);
        Storage::disk('public')->assertExists($filled->path);
    }

    public function test_an_unreadable_docx_fails_with_a_clear_message_and_is_not_sent(): void
    {
        $this->fakeAi(self::aiResult());
        $member = $this->member();

        $this->store($member, ['source' => self::docx('hasil-scan.docx', [''])])->assertRedirect();

        $draft = DocumentDraft::sole();
        $this->actingAs($member)->getJson(route('document-builder.ai-status', $draft))
            ->assertOk()
            ->assertJson(['status' => 'failed'])
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'hasil-scan.docx') && str_contains($message, 'tidak terbaca'));
        Http::assertNothingSent();

        // Coba Lagi tidak memakai file yang sama lagi.
        $this->assertNull($draft->fresh()->source_path);
        $this->assertSame([], Storage::disk('public')->allFiles(DocumentDraft::SOURCE_DIRECTORY));
        $this->actingAs($member)->get(route('document-builder.answers', $draft))
            ->assertOk()
            ->assertDontSee('hasil-scan.docx')
            ->assertDontSee('id="remove_source"', false);
    }

    public function test_recompose_reuses_the_stored_file_and_a_new_upload_replaces_it(): void
    {
        $member = $this->member();
        $this->store($member, ['mode' => 'manual', 'source' => self::docx('poin-lama.docx', ['Cek kelengkapan surat jalan'])])->assertRedirect();
        $draft = DocumentDraft::sole();
        Http::assertNothingSent();

        $this->actingAs($member)->get(route('document-builder.answers', $draft))
            ->assertOk()
            ->assertSee('poin-lama.docx')
            ->assertSee('Jangan pakai lagi');

        $this->fakeAi(self::aiResult());
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional'],
        ])->assertRedirect(route('document-builder.progress', $draft));
        Http::assertSent(fn (Request $request) => str_contains(self::parts($request)[0]['text'], 'Cek kelengkapan surat jalan'));

        $old = $draft->fresh()->source_path;
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'manual', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang'], 'source' => self::docx('poin-baru.docx', ['Cek stok rak']),
        ])->assertRedirect(route('document-builder.edit', $draft));
        $draft->refresh();
        $this->assertSame('poin-baru.docx', $draft->source_name);
        Storage::disk('public')->assertExists($draft->source_path);
        Storage::disk('public')->assertMissing($old);

        // Tidak memakai file lagi dan tanpa teks: AI ditolak, file tetap tersimpan.
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'remove_source' => '1', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional'],
        ])->assertSessionHasErrors('answers.raw_points');
        $this->assertSame('poin-baru.docx', $draft->fresh()->source_name);
    }

    public function test_logo_and_signers_are_entered_once_per_company(): void
    {
        $member = $this->member();
        $first = $this->jdDraft($member);

        $this->actingAs($member)->put(route('document-builder.update', $first), [
            'title' => 'Admin Gudang', 'company' => 'PT Contoh Abadi', 'is_leader' => '0',
            'logo' => UploadedFile::fake()->image('logo.png', 240, 120),
            'acknowledged_by_title' => 'HR Manager', 'acknowledged_by' => 'Rina Kusuma',
            'approved_by_title' => 'Direktur Utama', 'approved_by' => 'Hendra Wijaya',
        ])->assertSessionHasNoErrors();
        $first->refresh();
        $this->assertStringStartsWith('dokumen-builder/logo/', $first->logo_path);
        Storage::disk('public')->assertExists($first->logo_path);

        $this->store($member, ['mode' => 'manual', 'answers' => ['title' => 'Checker Gudang']])->assertRedirect();
        $second = DocumentDraft::latest('id')->first();
        $this->assertSame(
            [$first->logo_path, 'HR Manager', 'Rina Kusuma', 'Direktur Utama', 'Hendra Wijaya'],
            [$second->logo_path, $second->acknowledged_by_title, $second->acknowledged_by, $second->approved_by_title, $second->approved_by]
        );
        $this->actingAs($member)->get(route('document-builder.edit', $second))
            ->assertSeeInOrder(['Diketahui oleh,', 'HR Manager', 'Rina Kusuma', 'Disetujui oleh,', 'Direktur Utama', 'Hendra Wijaya']);

        // Badan usaha lain, atau kategori lain, tidak ikut.
        $this->store($member, ['mode' => 'manual', 'company' => 'CV Sumber Lain', 'answers' => ['title' => 'Driver']])->assertRedirect();
        $other = DocumentDraft::latest('id')->first();
        $this->assertNull($other->logo_path);
        $this->assertSame(['Assistant Human Capital Manager', 'Chief Executive Officer', null, null], [$other->acknowledged_by_title, $other->approved_by_title, $other->acknowledged_by, $other->approved_by]);
        $this->actingAs($member)->post(route('document-builder.store', DocumentCategory::where('code', 'SOP')->first()), [
            'mode' => 'manual', 'company' => 'PT Contoh Abadi', 'answers' => ['title' => 'SOP Gudang'],
        ])->assertRedirect();
        $this->assertNull(DocumentDraft::latest('id')->first()->approved_by);

        // Mengganti lalu menghapus logo draf kedua tidak mengubah draf pertama.
        $this->actingAs($member)->put(route('document-builder.update', $second), [
            'title' => 'Checker Gudang', 'is_leader' => '0', 'logo' => UploadedFile::fake()->image('logo-baru.jpg', 100, 100),
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($first->logo_path, $second->fresh()->logo_path);
        $this->actingAs($member)->put(route('document-builder.update', $second), ['title' => 'Checker Gudang', 'is_leader' => '0', 'remove_logo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($second->fresh()->logo_path);
        $this->assertSame($first->logo_path, $first->fresh()->logo_path);
        Storage::disk('public')->assertExists($first->logo_path);
    }

    public function test_the_word_file_puts_the_letterhead_in_the_page_header_and_lays_out_the_duty_table(): void
    {
        $member = $this->member();
        $logo = UploadedFile::fake()->image('logo.png', 300, 100);
        Storage::disk('public')->put('dokumen-builder/logo/contoh.png', $logo->get());
        $draft = $this->jdDraft($member, [
            'title' => 'Admin Gudang & Ekspedisi',
            'logo_path' => 'dokumen-builder/logo/contoh.png',
            'content' => [
                'summary' => 'Bertanggung jawab atas proses picking dan administrasi gudang.',
                'responsibilities' => ['Memeriksa barang masuk.', 'Mengawasi proses Picking barang.'],
                'administration' => ['Menginput data ke WMS.'],
                'reports' => ['Menyusun rekap stok.', 'Menyampaikan laporan stock opname bulanan.'],
                'foreign_terms' => ['picking', 'stock opname'],
            ],
        ]);

        $word = $this->wordParts($member, $draft);

        $this->assertNotFalse(simplexml_load_string($word['document']), 'document.xml harus XML yang sah');
        $this->assertNotFalse(simplexml_load_string($word['header']), 'header1.xml harus XML yang sah');
        $this->assertContains('word/media/rIdImage1.png', $word['files']);
        $this->assertStringContainsString('<w:headerReference w:type="default" r:id="rId2"/>', $word['document']);

        // Kop di header halaman: berulang di setiap halaman, nomor/revisi/tanggal kosong jadi "-".
        $this->assertStringContainsString('JOB DESCRIPTION', $word['header']);
        $this->assertStringContainsString('(Admin Gudang &amp; Ekspedisi)', $word['header']);
        $this->assertStringContainsString('PT Contoh Abadi', $word['header']);
        $this->assertStringContainsString('w:instr=" PAGE "', $word['header']);
        $this->assertStringContainsString('w:instr=" NUMPAGES "', $word['header']);
        $this->assertStringContainsString('r:embed="rIdImage1"', $word['header']);
        $this->assertMatchesRegularExpression('/Nomor<\/w:t>.*?<w:t xml:space="preserve">-<\/w:t>.*?Revisi<\/w:t>.*?>-<\/w:t>.*?Berlaku Tanggal<\/w:t>.*?>-<\/w:t>/s', $word['header']);
        $this->assertStringNotContainsString('JOB DESCRIPTION', $word['document']);

        // Tabel tugas: judul kolom berulang, nomor bersambung antarkategori, sel kategori digabung ke bawah.
        $table = $word['document'];
        $this->assertStringContainsString('<w:tblHeader/>', $table);
        preg_match('/TANGGUNG JAWAB<\/w:t>(.*?)KUALIFIKASI/s', $table, $duties);
        preg_match_all('/<w:t xml:space="preserve">(\d+)\.<\/w:t>/', $duties[1], $numbers);
        $this->assertSame(['1', '2', '3', '4', '5'], $numbers[1]);
        $this->assertSame(3, substr_count($duties[1], '<w:vMerge w:val="restart"/>'));
        $this->assertSame(2, substr_count($duties[1], '<w:vMerge/>'));
        $this->assertSame(1, substr_count($duties[1], '>Laporan</w:t>'));

        // Istilah asing miring, utuh per kata dan tanpa membedakan huruf besar.
        $this->assertStringContainsString('<w:r><w:rPr><w:i/></w:rPr><w:t xml:space="preserve">Picking</w:t></w:r>', $table);
        $this->assertStringContainsString('<w:r><w:rPr><w:i/></w:rPr><w:t xml:space="preserve">stock opname</w:t></w:r>', $table);
        $this->assertStringContainsString('Arial Narrow', $word['styles']);
    }

    public function test_the_word_file_has_no_borderless_table_that_word_would_show_as_a_grid(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member, [
            'is_leader' => true,
            'acknowledged_by_title' => 'Assistant Human Capital and General Affair Manager',
            'acknowledged_by' => 'Rina Kusuma',
            'approved_by_title' => 'Direktur Utama',
            'approved_by' => 'Hendra Wijaya',
            'content' => ['reports_to' => 'Kepala Gudang', 'education' => 'Minimal SMA/SMK', 'soft_skills' => ['Teliti']],
        ]);

        $document = $this->wordParts($member, $draft)['document'];
        $this->assertSame(1, substr_count($document, '<w:tbl>'), 'Hanya tabel tugas yang berupa tabel');
        $this->assertSame(1, substr_count($document, '<w:tblBorders>'));

        $xml = simplexml_load_string($document);
        $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $lines = array_map(function (SimpleXMLElement $p) {
            $p->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            return implode('', array_map(fn (SimpleXMLElement $node) => $node->getName() === 'tab' ? '|' : (string) $node, $p->xpath('w:r/w:t | w:r/w:tab')));
        }, $xml->xpath('//w:body/w:p'));

        foreach (['1|Nama Jabatan|:|Admin Gudang', '3|Kedudukan Dalam Organisasi', '|a. Atasan Langsung|:|Kepala Gudang', '|b. Bawahan Langsung|:|-', '1.|Pendidikan|:|Minimal SMA/SMK', '4.|Soft Skill|:|'] as $line) {
            $this->assertContains($line, $lines);
        }

        // Jabatan yang panjang turun baris di sisinya sendiri; nama kedua penanda tangan tetap sejajar.
        $this->assertSame(
            ['|Diketahui oleh,|Disetujui oleh,', '|Assistant Human Capital and General|Direktur Utama', '|Affair Manager|', '|Rina Kusuma|Hendra Wijaya'],
            array_slice(array_values(array_filter($lines)), -4)
        );
    }

    public function test_a_new_form_starts_with_revision_00_today_and_leader_level(): void
    {
        $this->actingAs($this->member())->get(route('document-builder.form', $this->jd()))
            ->assertOk()
            ->assertSee('name="revision" maxlength="20" value="00"', false)
            ->assertSee('name="effective_date"', false)
            ->assertSee('value="'.today()->format('Y-m-d').'"', false)
            ->assertSee('<option value="1" selected>Leader ke atas</option>', false)
            ->assertSee('placeholder="000/JD-..."', false)
            ->assertSee('Generate Dokumen')
            ->assertSee('Isi Manual')
            ->assertDontSee('q_purpose')
            ->assertDontSee('q_skills');
    }

    public function test_the_form_stores_the_number_revision_date_and_an_uploaded_logo_that_wins_over_the_carried_one(): void
    {
        $member = $this->member();
        Storage::disk('public')->put('dokumen-builder/logo/lama.png', UploadedFile::fake()->image('lama.png')->get());
        $this->jdDraft($member, ['logo_path' => 'dokumen-builder/logo/lama.png', 'approved_by' => 'Hendra Wijaya']);

        $this->store($member, [
            'mode' => 'manual',
            'document_number' => '012/JD-GDG/XII/2026',
            'revision' => '01',
            'effective_date' => '2026-12-15',
            'logo' => UploadedFile::fake()->image('logo-baru.png', 200, 80),
            'answers' => ['title' => 'Checker Gudang'],
        ])->assertRedirect();

        $draft = DocumentDraft::latest('id')->first();
        $this->assertSame(['012/JD-GDG/XII/2026', '01', '2026-12-15'], [$draft->document_number, $draft->revision, $draft->effective_date->format('Y-m-d')]);
        $this->assertNotSame('dokumen-builder/logo/lama.png', $draft->logo_path);
        $this->assertStringStartsWith('dokumen-builder/logo/', $draft->logo_path);
        Storage::disk('public')->assertExists($draft->logo_path);
        $this->assertSame('Hendra Wijaya', $draft->approved_by, 'penanda tangan tetap dibawa');

        $this->assertMatchesRegularExpression('/012\/JD-GDG\/XII\/2026<\/w:t>.*?>01<\/w:t>.*?>15\/12\/2026<\/w:t>/s', $this->wordParts($member, $draft)['header']);

        // Susun ulang lewat form mengubah kop yang sama.
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'manual', 'is_leader' => '0', 'document_number' => '013/JD-GDG/XII/2026', 'revision' => '02', 'effective_date' => '2026-12-20',
            'answers' => ['title' => 'Checker Gudang'],
        ])->assertRedirect(route('document-builder.edit', $draft));
        $draft->refresh();
        $this->assertSame(['013/JD-GDG/XII/2026', '02', '2026-12-20'], [$draft->document_number, $draft->revision, $draft->effective_date->format('Y-m-d')]);
    }

    public function test_the_preview_of_a_jobdesk_opens_the_paper_editor(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member, ['content' => ['responsibilities' => ['Memeriksa barang masuk.']]]);

        $this->actingAs($member)->get(route('document-builder.show', $draft))->assertRedirect(route('document-builder.edit', $draft));

        $this->actingAs($member)->get(route('document-builder.edit', $draft))
            ->assertOk()
            ->assertSee('data-jd-editor', false)
            ->assertSee('contenteditable="plaintext-only"', false)
            ->assertSee('jobdesk-editor.js?v=', false)
            ->assertDontSee('ada di file Word');
    }

    public function test_the_ms_office_skill_comes_first_and_only_once(): void
    {
        $this->fakeAi(
            self::aiResult(['hard_skills' => ['Menguasai Microsoft Excel']]),
            self::aiResult(['hard_skills' => ['Menguasai Microsoft Office dan email']]),
            self::aiResult(['hard_skills' => ['Memahami alur gudang', self::OFFICE]]),
        );
        $member = $this->member();

        $this->store($member, ['answers' => ['raw_points' => 'cek barang']])->assertRedirect();
        $draft = DocumentDraft::sole();
        $this->assertSame([self::OFFICE, 'Menguasai Microsoft Excel'], $draft->content['hard_skills'], 'Excel saja belum cukup');

        $recompose = fn () => $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional', 'raw_points' => 'cek barang'],
        ])->assertRedirect();

        $recompose();
        $this->assertSame(['Menguasai Microsoft Office dan email'], $draft->fresh()->content['hard_skills']);

        $recompose();
        $this->assertSame(['Memahami alur gudang', self::OFFICE], $draft->fresh()->content['hard_skills']);
    }

    public function test_empty_soft_skills_get_the_default_list(): void
    {
        $this->fakeAi(self::aiResult(['soft_skills' => []]));
        $this->store($this->member(), ['answers' => ['raw_points' => 'cek barang']])->assertRedirect();

        $skills = DocumentDraft::sole()->content['soft_skills'];
        $this->assertCount(7, $skills);
        $this->assertSame('Kemampuan komunikasi yang baik', $skills[0]);
        $this->assertSame([], array_filter($skills, fn (string $skill) => str_ends_with($skill, '.')), 'kualifikasi tanpa titik penutup');
    }

    public function test_common_foreign_terms_found_in_the_text_are_italic_and_brands_are_not(): void
    {
        $this->fakeAi(self::aiResult([
            'responsibilities' => ['Mengelola campaign toko di Shopee.', 'Memantau dashboard stok harian.'],
            'foreign_terms' => ['picking', 'Shopee', 'TikTok Shop'],
        ]));
        $member = $this->member();
        $this->store($member, ['answers' => ['raw_points' => 'kelola campaign']])->assertRedirect();

        $terms = array_map('mb_strtolower', DocumentDraft::sole()->content['foreign_terms']);
        foreach (['picking', 'campaign', 'dashboard', 'microsoft excel', 'ms. office', 'microsoft powerpoint'] as $term) {
            $this->assertContains($term, $terms);
        }
        foreach (['shopee', 'tiktok shop', 'voucher', 'live streaming', 'area'] as $term) {
            $this->assertNotContains($term, $terms);
        }
        $this->assertSame(count($terms), count(array_unique($terms)));

        $document = $this->wordParts($member, DocumentDraft::sole())['document'];
        $this->assertStringContainsString('<w:i/></w:rPr><w:t xml:space="preserve">campaign</w:t>', $document);
        $this->assertStringNotContainsString('<w:i/></w:rPr><w:t xml:space="preserve">Shopee</w:t>', $document);
    }

    public function test_an_empty_duty_category_keeps_its_row_in_the_editor_and_the_word_file(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member, ['content' => ['responsibilities' => ['Memeriksa barang masuk.', 'Menata rak.']]]);

        $this->actingAs($member)->get(route('document-builder.edit', $draft))
            ->assertOk()
            ->assertSeeInOrder(['Menata rak.', 'data-list="administration"', 'Administrasi', 'data-list="reports"', 'Laporan'], false);

        preg_match('/TANGGUNG JAWAB<\/w:t>(.*?)KUALIFIKASI/s', $this->wordParts($member, $draft)['document'], $duties);
        $this->assertSame(1, substr_count($duties[1], '>Administrasi</w:t>'));
        $this->assertSame(1, substr_count($duties[1], '>Laporan</w:t>'));
        $this->assertSame(3, substr_count($duties[1], '<w:vMerge w:val="restart"/>'));
    }

    public function test_a_new_company_gets_the_default_signer_titles_and_a_file_named_after_the_position(): void
    {
        $member = $this->member();
        $this->store($member, ['mode' => 'manual', 'answers' => ['title' => 'Admin Gudang & Ekspedisi']])->assertRedirect();

        $draft = DocumentDraft::sole();
        $this->assertSame(['Assistant Human Capital Manager', 'Chief Executive Officer'], [$draft->acknowledged_by_title, $draft->approved_by_title]);
        $this->assertNull($draft->acknowledged_by);
        $this->assertNull($draft->approved_by);

        $this->actingAs($member)->get(route('document-builder.word', $draft))->assertDownload('Jobdesk_Admin_Gudang_Ekspedisi.docx');
        $this->assertStringContainsString('Assistant Human Capital Manager', $this->wordParts($member, $draft)['document']);
    }

    public function test_saving_with_word_downloads_the_file_and_a_failed_save_keeps_the_edits(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member);

        $this->actingAs($member)->put(route('document-builder.update', $draft), [
            'title' => 'Admin Gudang', 'is_leader' => '0', 'after' => 'word',
            'content' => ['responsibilities' => ['Memeriksa barang masuk.']],
        ])->assertDownload('Jobdesk_Admin_Gudang.docx');
        $this->assertSame(['Memeriksa barang masuk.'], $draft->fresh()->content['responsibilities']);

        $this->actingAs($member)->from(route('document-builder.edit', $draft))->put(route('document-builder.update', $draft), [
            'title' => '', 'is_leader' => '1', 'effective_date' => '2026-12-31', 'document_number' => str_repeat('X', 61),
            'content' => ['responsibilities' => ['Poin yang belum tersimpan.']],
        ])->assertRedirect(route('document-builder.edit', $draft));
        $this->assertSame(['Memeriksa barang masuk.'], $draft->fresh()->content['responsibilities']);

        // Pesan error tampil di isiannya dan suntingan yang gagal disimpan tetap ada di kertas.
        $this->actingAs($member)->get(route('document-builder.edit', $draft))
            ->assertOk()
            ->assertSee('Poin yang belum tersimpan.')
            ->assertSee('31/12/2026')
            ->assertSee('<option value="1" selected>Leader ke atas</option>', false)
            ->assertSee('data-error-for="title">Judul wajib diisi.</div>', false)
            ->assertSee('Nomor dokumen maksimal berisi 60 karakter.')
            ->assertSee('"unsaved":true', false);
        $this->actingAs($member)->get(route('document-builder.edit', $draft))->assertSee('"unsaved":false', false);
    }

    public function test_a_draft_from_before_the_company_template_keeps_its_content(): void
    {
        $member = $this->member();
        $old = [
            'summary' => 'Menjaga administrasi gudang tertib.',
            'position' => [['title' => 'Atasan langsung', 'text' => 'Kepala Gudang'], ['title' => 'Bawahan', 'text' => 'Helper']],
            'responsibilities' => [['title' => 'Akurasi stok', 'text' => 'Mencocokkan stok fisik dengan sistem.']],
            'daily_activities' => ['Menginput barang masuk.'],
            'authority' => ['Menolak dokumen tidak lengkap.'],
            'kpi' => ['Selisih stok di bawah 1%'],
            'qualifications' => ['Minimal D3.', 'Pengalaman 1 tahun di gudang.', 'Memiliki SIM C'],
            'competencies' => ['Microsoft Excel'],
            'relations' => [['title' => 'Finance', 'text' => 'Rekonsiliasi']],
            'working_conditions' => 'Senin sampai Jumat.',
        ];
        $draft = $this->jdDraft($member, ['content' => $old, 'answers' => [
            'title' => 'Admin Gudang', 'purpose' => 'Menjaga stok akurat', 'reports_to' => 'Melapor ke Kepala Gudang, tidak membawahi staf',
            'daily' => 'Input barang masuk', 'authority' => 'Menolak dokumen tidak lengkap', 'kpi' => 'Selisih di bawah 1%',
        ]]);
        $staff = $this->jdDraft($member, ['content' => [...$old, 'authority' => []]]);
        $new = $this->jdDraft($member, ['is_leader' => true, 'content' => self::aiResult(['authority' => []])]);

        $migration = require database_path('migrations/2026_12_30_100100_convert_jobdesk_drafts_to_the_company_template.php');
        $migration->up();
        $migration->up();

        $sections = $draft->refresh()->load('category')->sections();
        $this->assertSame('Kepala Gudang', $sections['reports_to']);
        $this->assertSame('Helper', $sections['subordinates']);
        $this->assertSame(['Akurasi stok: Mencocokkan stok fisik dengan sistem.', 'Menginput barang masuk.'], $sections['responsibilities']);
        $this->assertSame(['Menolak dokumen tidak lengkap.'], $sections['authority']);
        $this->assertSame('Minimal D3; Memiliki SIM C', $sections['education']);
        $this->assertSame('Pengalaman 1 tahun di gudang', $sections['experience']);
        $this->assertSame(['Microsoft Excel'], $sections['hard_skills']);
        $this->assertTrue($draft->is_leader);
        $this->assertFalse($staff->refresh()->is_leader);
        $this->assertTrue($new->refresh()->is_leader, 'draf template baru tidak disentuh');
        $this->assertSame(self::aiResult(['authority' => []]), $new->content);

        // Susun Ulang menampilkan jawaban lama sebagai poin mentah, dan kalimat "Melapor ke ..." tidak jadi nama atasan.
        $rawPoints = "Tujuan posisi: Menjaga stok akurat\nInput barang masuk\nWewenang: Menolak dokumen tidak lengkap";
        $this->assertSame($rawPoints, $draft->answers['raw_points']);
        $this->actingAs($member)->get(route('document-builder.answers', $draft))
            ->assertOk()
            ->assertSee($rawPoints)
            ->assertSee('name="answers[reports_to]" value="Kepala Gudang"', false);

        // Bagian yang tidak punya tempat di template perusahaan tetap ada setelah disimpan dari editor.
        $this->actingAs($member)->put(route('document-builder.update', $draft), [
            'title' => 'Admin Gudang', 'is_leader' => '1', 'content' => [...$sections, 'kpi' => ['disisipkan']],
        ])->assertSessionHasNoErrors();
        $this->assertSame($old['kpi'], $draft->refresh()->content['kpi']);
        $this->assertSame($old['relations'], $draft->content['relations']);
        $this->assertSame('Kepala Gudang', $draft->content['reports_to']);

        // Begitu juga setelah disusun ulang AI, dan Wewenang yang tidak dipakai level Staff.
        $this->fakeAi(self::aiResult());
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Operasional', 'raw_points' => 'cek barang'],
        ])->assertRedirect();
        $this->assertSame($old['kpi'], $draft->refresh()->content['kpi']);
        $this->assertSame(['Menolak dokumen tidak lengkap.'], $draft->content['authority']);
        $this->assertContains('Memeriksa barang masuk setiap pagi.', $draft->content['responsibilities']);
    }

    public function test_the_superior_and_subordinates_typed_in_the_form_are_on_the_paper_without_ai(): void
    {
        $member = $this->member();
        $this->store($member, ['mode' => 'manual', 'answers' => ['reports_to' => 'Kepala Gudang', 'subordinates' => 'Helper']])->assertRedirect();

        $draft = DocumentDraft::sole();
        $this->actingAs($member)->get(route('document-builder.edit', $draft))->assertSeeInOrder(['Atasan Langsung', 'Kepala Gudang', 'Bawahan Langsung', 'Helper']);
        $this->assertFalse($draft->hasContent(), 'identitas dari form belum berarti dokumennya tersusun');

        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'manual', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'reports_to' => 'Manager Gudang'],
        ])->assertRedirect();
        $this->assertSame(['Manager Gudang', ''], [$draft->refresh()->content['reports_to'], $draft->content['subordinates']]);
    }

    public function test_corrections_on_the_paper_are_kept_when_the_jobdesk_is_composed_again(): void
    {
        $this->fakeAi(self::aiResult(), self::aiResult());
        $member = $this->member();
        $this->store($member, ['answers' => ['raw_points' => 'cek barang', 'reports_to' => 'Kepala Gudang']])->assertRedirect();
        $draft = DocumentDraft::sole();

        $this->actingAs($member)->put(route('document-builder.update', $draft), [
            'title' => 'Admin Gudang Senior', 'department' => 'Logistik', 'is_leader' => '0',
            'content' => [...$draft->content, 'reports_to' => 'Manager Gudang', 'subordinates' => 'Helper'],
        ])->assertSessionHasNoErrors();

        $this->actingAs($member)->get(route('document-builder.answers', $draft))
            ->assertOk()
            ->assertSee('name="answers[title]" value="Admin Gudang Senior"', false)
            ->assertSee('name="answers[department]" value="Logistik"', false)
            ->assertSee('name="answers[reports_to]" value="Manager Gudang"', false)
            ->assertSee('name="answers[subordinates]" value="Helper"', false);

        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => $draft->refresh()->formAnswers(),
        ])->assertRedirect();
        $this->assertSame('Manager Gudang', $draft->refresh()->content['reports_to']);
        $this->assertContains('Membuat dan menyerahkan Laporan Pertanggungjawaban (LPJ) kepada Manager Gudang setiap minggunya.', $draft->content['reports']);
    }

    public function test_saving_from_a_page_that_is_out_of_date_does_not_overwrite_newer_work(): void
    {
        $member = $this->member();
        $draft = $this->jdDraft($member);
        $open = function () use ($member, $draft): array {
            $html = $this->actingAs($member)->get(route('document-builder.edit', $draft))->getContent();
            preg_match('/name="edit_token" value="([^"]+)"/', $html, $page);
            preg_match('/name="opened_token" value="([^"]*)"/', $html, $opened);

            return ['edit_token' => $page[1], 'opened_token' => $opened[1]];
        };
        $save = fn (array $page, string $point, array $extra = []) => $this->actingAs($member)->put(route('document-builder.update', $draft), [
            'title' => 'Admin Gudang', 'is_leader' => '0', 'content' => ['responsibilities' => [$point]], ...$page, ...$extra,
        ]);
        $saved = fn () => $draft->refresh()->content['responsibilities'];

        $old = $open();
        $current = $open();

        // Word menyimpan tanpa memuat ulang halaman, jadi simpanan berikutnya dari halaman yang sama tetap diterima.
        $save($current, 'Memeriksa barang masuk.', ['after' => 'word'])->assertDownload();
        $save($current, 'Memeriksa barang masuk setiap pagi.')->assertSessionHas('success');

        $save($old, 'Suntingan dari tab lama.')->assertRedirect(route('document-builder.edit', $draft))->assertSessionHas('error');
        $this->assertSame(['Memeriksa barang masuk setiap pagi.'], $saved());

        // Suntingannya tetap di kertas; Simpan sekali lagi berarti memang mau menimpa.
        $html = $this->actingAs($member)->get(route('document-builder.edit', $draft))->assertSee('Suntingan dari tab lama.')->assertSee('"unsaved":true', false)->getContent();
        preg_match('/name="opened_token" value="([^"]*)"/', $html, $opened);
        $save(['edit_token' => 'halaman-baru', 'opened_token' => $opened[1]], 'Suntingan dari tab lama.')->assertSessionHas('success');
        $this->assertSame(['Suntingan dari tab lama.'], $saved());

        // Hasil susun ulang AI juga tidak tertimpa halaman yang dibuka sebelumnya.
        $before = $open();
        $this->fakeAi(self::aiResult());
        $this->actingAs($member)->post(route('document-builder.recompose', $draft), [
            'mode' => 'ai', 'is_leader' => '0', 'answers' => ['title' => 'Admin Gudang', 'department' => 'Gudang', 'raw_points' => 'cek barang'],
        ])->assertRedirect();
        $save($before, 'Suntingan sebelum susun ulang.')->assertSessionHas('error');
        $this->assertContains('Memeriksa barang masuk setiap pagi.', $saved());
    }

    public function test_filling_in_by_hand_starts_from_the_pasted_points(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'The model is overloaded.']], 503)]);
        $member = $this->member();
        $this->store($member, ['answers' => ['raw_points' => "- terima barang dari supplier\n2. input barang masuk\n\n"]])->assertRedirect();
        $draft = DocumentDraft::sole();

        $message = $this->actingAs($member)->getJson(route('document-builder.ai-status', $draft))->assertJson(['status' => 'failed'])->json('message');
        $this->assertSame('Google Gemini sedang sibuk. Tunggu beberapa menit lalu coba lagi.', $message);
        $this->actingAs($member)->get(route('document-builder.index'))->assertSee('Belum diisi')->assertDontSee(route('document-builder.word', $draft));

        $this->actingAs($member)->get(route('document-builder.edit', $draft))
            ->assertSeeInOrder(['>terima barang dari supplier<', '>input barang masuk<'], false);
        $this->assertFalse($draft->refresh()->hasContent(), 'belum tersimpan sebelum pengguna menekan Simpan');

        $this->actingAs($member)->put(route('document-builder.update', $draft), [
            'title' => 'Admin Gudang', 'is_leader' => '0', 'content' => ['responsibilities' => ['Menerima barang.']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('document-builder.edit', $draft))->assertDontSee('terima barang dari supplier');
        $this->actingAs($member)->get(route('document-builder.index'))->assertDontSee('Belum diisi')->assertSee(route('document-builder.word', $draft));
    }

    public function test_the_level_follows_the_position_name_until_it_is_chosen(): void
    {
        foreach (['Supervisor Toko', 'SPV Gudang', 'Kepala Cabang', 'Area Manager', 'Asisten Manajer', 'Team Leader', 'HEAD OF MARKETING'] as $title) {
            $this->assertTrue(JobDescription::isLeaderTitle($title), $title);
        }
        foreach (['Admin Gudang', 'Staff Leadership Training', 'Kasir', 'Driver', 'Headset Operator'] as $title) {
            $this->assertFalse(JobDescription::isLeaderTitle($title), $title);
        }

        $pic = $this->member();
        $documentRequest = DocumentRequest::create([
            'code' => 'JD-20261228-QA01', 'document_category_id' => $this->jd()->id, 'nama' => 'Sari Wulandari', 'divisi' => 'Operasional',
            'departemen' => 'Gudang', 'atasan' => 'Kepala Gudang', 'whatsapp' => '081200000001', 'email' => 'sari@example.test', 'tanggal' => today(),
        ]);
        $process = OdDocument::create([
            'title' => 'Admin Gudang', 'jenis' => 'JD', 'badan_usaha' => 'PT Contoh Abadi', 'pic_user_id' => $pic->id,
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
            'submitted_at' => today(), 'month' => today()->format('Y-m'), 'document_request_id' => $documentRequest->id,
        ]);
        $this->actingAs($pic)->get(route('document-builder.form', ['category' => $this->jd(), 'permintaan' => $process->id]))
            ->assertOk()
            ->assertSee('<option value="0" selected>Staff / Non-Leader</option>', false)
            ->assertSee('data-leader-titles="', false);

        // Draf yang sudah ada memakai level yang tersimpan, apa pun nama posisinya.
        $draft = $this->jdDraft($pic, ['is_leader' => true]);
        $this->actingAs($pic)->get(route('document-builder.answers', $draft))
            ->assertSee('<option value="1" selected>Leader ke atas</option>', false)
            ->assertDontSee('data-leader-titles="', false);
    }

    public function test_a_text_file_saved_by_notepad_in_any_encoding_reaches_the_ai(): void
    {
        $text = 'Cek barang – 100% sesuai';
        $files = [
            'ansi.txt' => mb_convert_encoding($text, 'Windows-1252', 'UTF-8'),
            'unicode.txt' => "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'),
            'utf8-bom.txt' => "\xEF\xBB\xBF".$text,
        ];
        $this->fakeAi(...array_fill(0, count($files), self::aiResult()));
        $member = $this->member();

        foreach ($files as $name => $bytes) {
            $this->store($member, ['source' => UploadedFile::fake()->createWithContent($name, $bytes)])->assertRedirect();
            $this->assertTrue(DocumentDraft::latest('id')->first()->hasContent(), $name);
            Http::assertSent(fn (Request $request) => str_ends_with(self::parts($request)[0]['text'], "{$name} ---\n\n{$text}"));
        }
    }

    public function test_each_part_of_the_letterhead_comes_from_the_last_draft_that_has_it(): void
    {
        $member = $this->member();
        $signed = $this->jdDraft($member, ['logo_path' => 'dokumen-builder/logo/pt.png', 'approved_by' => 'Hendra Wijaya', 'approved_by_title' => 'Direktur Utama']);
        // Dibuat tanpa badan usaha, lalu badan usahanya ditulis di kertas: tanpa logo dan nama, hanya jabatan bawaan.
        $this->jdDraft($member, ['acknowledged_by_title' => 'HR Manager', 'approved_by_title' => 'Chief Executive Officer']);

        $this->store($member, ['mode' => 'manual', 'answers' => ['title' => 'Checker Gudang']])->assertRedirect();
        $new = DocumentDraft::latest('id')->first();
        $this->assertSame(
            ['dokumen-builder/logo/pt.png', 'Hendra Wijaya', 'Direktur Utama', null, 'HR Manager'],
            [$new->logo_path, $new->approved_by, $new->approved_by_title, $new->acknowledged_by, $new->acknowledged_by_title]
        );

        // Draf lama tanpa kop mendapatkannya saat disusun ulang; penanda tangan yang sudah diisi tidak diganti.
        $old = $this->jdDraft($member, ['company' => 'PT Lama', 'approved_by_title' => 'Kepala Cabang']);
        $this->actingAs($member)->post(route('document-builder.recompose', $old), [
            'mode' => 'manual', 'is_leader' => '0', 'company' => $signed->company, 'answers' => ['title' => 'Admin Gudang'],
        ])->assertRedirect();
        $old->refresh();
        $this->assertSame(
            ['dokumen-builder/logo/pt.png', null, 'Kepala Cabang', 'HR Manager'],
            [$old->logo_path, $old->approved_by, $old->approved_by_title, $old->acknowledged_by_title]
        );
    }

    public function test_customized_steps_from_before_the_company_template_get_the_source_step(): void
    {
        $category = $this->jd();
        $migration = require database_path('migrations/2026_12_30_100200_add_source_step_to_customized_jobdesk_steps.php');
        $migration->up();
        $this->assertSame(0, $category->builderQuestions()->count(), 'langkah bawaan tidak disalin ke pengaturan');

        $category->builderQuestions()->createMany([
            ['key' => 'title', 'label' => 'Nama Posisi', 'type' => 'input', 'required' => true, 'sort' => 1],
            ['key' => 'department', 'label' => 'Divisi / Departemen', 'type' => 'input', 'required' => true, 'sort' => 2],
            ['key' => 'purpose', 'label' => 'Tujuan Utama Posisi', 'type' => 'textarea', 'required' => true, 'sort' => 3],
            ['key' => 'reports_to', 'label' => 'Atasan dan Bawahan', 'type' => 'input', 'required' => false, 'sort' => 4],
            ['key' => 'q_shift01', 'label' => 'Pola Shift', 'type' => 'input', 'required' => false, 'sort' => 5],
        ]);
        $migration->up();
        $migration->up();

        $steps = $category->builderQuestions()->orderBy('sort')->pluck('label', 'key')->all();
        $this->assertSame([
            'title' => 'Nama Posisi', 'department' => 'Divisi / Departemen', 'raw_points' => 'Poin Jobdesk', 'purpose' => 'Tujuan Utama Posisi',
            'reports_to' => 'Atasan Langsung', 'subordinates' => 'Bawahan Langsung', 'q_shift01' => 'Pola Shift',
        ], $steps);
        $this->actingAs($this->member())->get(route('document-builder.form', $category))->assertOk()->assertSee('Upload Dokumen Mentah')->assertSee('Pola Shift');
    }

    public function test_an_extra_step_reaches_the_form_and_the_prompt_and_a_removed_step_disappears(): void
    {
        $category = $this->jd();
        $category->builderQuestions()->createMany([
            ['key' => 'title', 'label' => 'Nama Posisi', 'type' => 'input', 'required' => true, 'sort' => 1],
            ['key' => 'department', 'label' => 'Divisi', 'type' => 'input', 'required' => false, 'sort' => 2],
            ['key' => 'raw_points', 'label' => 'Poin Jobdesk Mentah', 'type' => 'textarea', 'required' => true, 'sort' => 3],
            ['key' => 'subordinates', 'label' => 'Bawahan Langsung', 'type' => 'input', 'required' => false, 'sort' => 4],
            ['key' => 'q_shift01', 'label' => 'Pola Shift', 'type' => 'input', 'required' => false, 'sort' => 5],
        ]);
        $member = $this->member();

        $this->actingAs($member)->get(route('document-builder.form', $category))
            ->assertOk()
            ->assertSee('Pola Shift')
            ->assertSee('name="answers[q_shift01]"', false)
            ->assertDontSee('name="answers[reports_to]"', false)
            ->assertSee('name="answers[subordinates]"', false);

        $this->fakeAi(self::aiResult());
        $this->store($member, ['answers' => ['raw_points' => 'cek barang', 'q_shift01' => 'Tiga shift bergantian']])->assertRedirect();

        Http::assertSent(fn (Request $request) => str_contains(self::prompt($request), 'Pola Shift')
            && str_contains(self::prompt($request), 'Tiga shift bergantian'));
    }
}
