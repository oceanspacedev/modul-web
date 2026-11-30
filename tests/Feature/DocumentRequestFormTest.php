<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\DocumentRequestField;
use App\Models\OdDocument;
use App\Models\OdDocumentAttachment;
use App\Models\User;
use App\Services\Helpdesk\FormSchema;
use App\Support\DocumentRequestForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Form Pengajuan per Kategori Dokumen: kolom bawaan, pengaturan oleh OD Leader, dan dampaknya ke form web, API
 * helpdesk, penyimpanan, serta Permintaan Masuk.
 */
class DocumentRequestFormTest extends TestCase
{
    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        Storage::fake();

        $this->leader = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $this->leader->setOdReportAccess(User::OD_LEADER);
        $this->leader = $this->leader->fresh();
    }

    private function category(string $code): DocumentCategory
    {
        return DocumentCategory::where('code', $code)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function payload(DocumentCategory $category, array $process, array $overrides = []): array
    {
        return [
            'kategori' => $category->id,
            'nama' => 'Budi Pemohon',
            'divisi' => 'General Affair Aset',
            'departemen' => 'Warehouse',
            'whatsapp' => '081234567890',
            'email' => 'budi@mediaselular.com',
            'badan_usaha' => 'TEST AREA',
            'proses' => [['judul' => 'Penerimaan barang', 'prioritas' => 'High', ...$process]],
            'obs_tanggal_1' => '2026-11-20',
            'idempotency_key' => 'kunci-'.uniqid(),
            ...$overrides,
        ];
    }

    /** Form SOP versi OD Leader: uraian diubah, sistem dihapus, ditambah PIC observasi, lokasi, dan foto. */
    private function customizeSop(): DocumentCategory
    {
        $sop = $this->category('SOP');
        $this->actingAs($this->leader)->put(route('document-category.request-form.update', $sop), ['fields' => [
            ['key' => 'tujuan', 'type' => 'textarea', 'label' => 'Deskripsi', 'required' => '1', 'min_length' => 10, 'max_length' => 5000],
            ['key' => '', 'type' => 'text', 'label' => 'PIC yang diobservasi', 'required' => '1', 'help' => 'Nama dan nomor WA orang yang menjalankan proses.'],
            ['key' => '', 'type' => 'choice', 'label' => 'Lokasi', 'options' => "Gudang\nToko\nKantor"],
            ['key' => '', 'type' => 'file', 'label' => 'Foto proses', 'extensions' => ['jpg,jpeg', 'png'], 'max_mb' => 5, 'max_files' => 2],
            ['key' => 'lampiran', 'type' => 'file', 'label' => 'Lampiran pendukung', 'extensions' => ['pdf'], 'max_mb' => 20, 'max_files' => 5],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success');

        return $sop->fresh();
    }

    public function test_default_fields_follow_the_feedback_per_category(): void
    {
        // Semua kategori biasa: uraian 10–5000 karakter; lampiran dokumen kantor dan gambar.
        foreach (['SOP', 'SE', 'MEMO', 'IK'] as $code) {
            $fields = DocumentRequestForm::fields($this->category($code))->keyBy('key');
            $this->assertSame([10, 5000], [$fields['tujuan']->min_length, $fields['tujuan']->maxLength()], $code);
            $this->assertContains('png', $fields['lampiran']->fileExtensions(), $code);
            $this->assertContains('pptx', $fields['lampiran']->fileExtensions(), $code);
            // Sistem/alat hanya untuk IK dan kategori lain di luar SOP, SE, MEMO.
            $this->assertSame($code === 'IK', $fields->has('sistem'), $code);
            // IK boleh 20 MB per file.
            $this->assertSame($code === 'IK' ? 20 : 10, $fields['lampiran']->maxMb(), $code);
        }

        // Kategori bertemplate: keterangan dan template terisi (boleh gambar), dengan tombol unduh template di atasnya.
        $jd = $this->category('JD');
        $jd->update(['template_path' => 'kategori-dokumen/template/jd.docx', 'template_name' => 'Template JD.docx']);
        $fields = DocumentRequestForm::fields($jd->fresh())->keyBy('key');
        $this->assertSame(['jenis_pengajuan', 'template'], $fields->keys()->all());
        $this->assertTrue($fields['template']->show_template);
        $this->assertContains('jpg', $fields['template']->fileExtensions());

        $html = $this->get(route('document-request.create', ['kategori' => 'JD']))->assertOk()->getContent();
        $this->assertStringContainsString('Silakan unduh template, isi, kemudian unggah pada kolom di bawah ini.', $html);
        $this->assertStringContainsString(route('document-request.template', $jd), $html);
    }

    public function test_leader_customizes_the_form_and_requesters_fill_it(): void
    {
        $sop = $this->customizeSop();

        $fields = $sop->requestFields;
        $this->assertSame(['textarea', 'text', 'choice', 'file', 'file'], $fields->pluck('type')->all());
        $this->assertSame(['tujuan', 'lampiran'], [$fields[0]->key, $fields[4]->key]);
        $this->assertStringStartsWith('f_', $fields[1]->key);
        $this->assertSame(['Gudang', 'Toko', 'Kantor'], $fields[2]->options);
        $this->assertSame(['jpg', 'jpeg', 'png'], $fields[3]->extensions);
        [$pic, $lokasi, $foto] = [$fields[1]->key, $fields[2]->key, $fields[3]->key];

        // Form web menampilkan kolom baru dan tidak lagi menanyakan sistem/alat.
        $this->get(route('document-request.create', ['kategori' => 'SOP']))->assertOk()
            ->assertSee('PIC yang diobservasi')->assertSee('Nama dan nomor WA orang yang menjalankan proses.')
            ->assertSee('name="proses[0]['.$foto.'][]"', false)
            ->assertDontSee('id="proses-0-'.$sop->id.'-sistem"', false);

        // Kolom wajib dan pilihan divalidasi.
        $this->post(route('document-request.store'), $this->payload($sop, ['tujuan' => 'Uraian cukup panjang.', $lokasi => 'Pasar']))
            ->assertSessionHasErrors(['proses.0.'.$pic, 'proses.0.'.$lokasi]);
        $this->post(route('document-request.store'), $this->payload($sop, [
            'tujuan' => 'Uraian cukup panjang.', $pic => 'Andi', $foto => [UploadedFile::fake()->create('alur.pdf', 10)],
        ]))->assertSessionHasErrors('proses.0.'.$foto.'.0');
        $this->assertSame(0, DocumentRequest::count());

        $this->post(route('document-request.store'), $this->payload($sop, [
            'tujuan' => str_repeat('Uraian panjang. ', 200),
            'sistem' => 'Diabaikan karena kolomnya sudah dihapus',
            $pic => 'Andi (0812)',
            $lokasi => 'Gudang',
            $foto => [UploadedFile::fake()->image('proses.jpg')],
            'lampiran' => [UploadedFile::fake()->create('sop-lama.pdf', 15 * 1024, 'application/pdf')],
        ]))->assertSessionHasNoErrors();

        $document = OdDocument::sole();
        $this->assertNull($document->sistem);
        $this->assertSame(['PIC yang diobservasi' => 'Andi (0812)', 'Lokasi' => 'Gudang'], collect($document->extraAnswers())->pluck('value', 'label')->all());
        $this->assertSame([$foto, 'lampiran'], $document->attachments()->orderBy('id')->pluck('field_key')->all());
        $this->assertSame(OdDocumentAttachment::KIND_LAMPIRAN, $document->attachments()->first()->kind);

        // Permintaan Masuk menampilkan isian dan file per kolom.
        $this->actingAs($this->leader)->get(route('od-report.requests.show', $document->documentRequest))->assertOk()
            ->assertSee('PIC yang diobservasi')->assertSee('Andi (0812)')->assertSee('Foto proses')->assertSee('proses.jpg')->assertSee('sop-lama.pdf');

        // Kolom yang kemudian dihapus tetap terbaca di pengajuan lama.
        $this->actingAs($this->leader)->delete(route('document-category.request-form.reset', $sop));
        $this->assertSame('Andi (0812)', $document->fresh()->extraAnswers()[0]['value']);
    }

    public function test_helpdesk_form_and_submission_follow_the_category_form(): void
    {
        $sop = $this->customizeSop();
        [$pic, $lokasi, $foto] = $sop->requestFields->slice(1, 3)->pluck('key')->all();

        $proses = collect(FormSchema::for($sop)['fields'])->firstWhere('key', 'proses')['fields'];
        $this->assertSame(['judul', 'prioritas', 'tujuan', $pic, $lokasi, $foto, 'lampiran'], array_column($proses, 'key'));
        $byKey = collect($proses)->keyBy('key');
        $this->assertSame(['text', true], [$byKey[$pic]['type'], $byKey[$pic]['required']]);
        $this->assertSame('radio', $byKey[$lokasi]['type']);
        $this->assertSame(['files', ['accept' => ['jpg', 'jpeg', 'png'], 'max_kb' => 5 * 1024, 'max_files' => 2]], [$byKey[$foto]['type'], $byKey[$foto]['rules']]);
        $this->assertSame(['min' => 10, 'max' => 5000], $byKey['tujuan']['rules']);
    }

    public function test_only_the_od_leader_manages_the_form_and_bad_settings_are_rejected(): void
    {
        $sop = $this->category('SOP');
        $staff = User::factory()->staff()->create();
        $this->actingAs($staff)->get(route('document-category.request-form.edit', $sop))->assertRedirect();

        $this->actingAs($this->leader)->get(route('document-category.request-form.edit', $sop))->assertOk()
            ->assertSee('Form Pengajuan · SOP')->assertSee('Masih bawaan')->assertSee('Kolom inti')->assertSee('Lampiran pendukung');

        $update = fn (array $fields) => $this->actingAs($this->leader)->put(route('document-category.request-form.update', $sop), ['fields' => $fields]);
        $update([['key' => '', 'type' => 'choice', 'label' => 'Satu pilihan', 'options' => 'Ya']])->assertSessionHasErrors('fields');
        $update([['key' => '', 'type' => 'file', 'label' => 'File', 'extensions' => []]])->assertSessionHasErrors('fields');
        $update([['key' => '', 'type' => 'file', 'label' => 'File', 'extensions' => ['pdf'], 'max_mb' => 50]])->assertSessionHasErrors('fields.0.max_mb');
        $update([['key' => '', 'type' => 'text', 'label' => 'Teks', 'max_length' => 999]])->assertSessionHasErrors('fields');
        $this->assertSame(0, $sop->requestFields()->count());

        // Tipe kolom bawaan tidak bisa diganti.
        $update([['key' => 'tujuan', 'type' => 'file', 'label' => 'Uraian', 'extensions' => ['pdf']]])->assertSessionHasNoErrors();
        $this->assertSame(DocumentRequestField::TYPE_TEXTAREA, $sop->requestFields()->sole()->type);
    }

    public function test_template_file_is_managed_from_the_form_page_and_the_list_links_to_it(): void
    {
        $jd = $this->category('JD');
        $this->actingAs($this->leader)->get(route('document-category.index'))->assertOk()
            ->assertSee(route('document-category.request-form.edit', $jd), false);

        $this->actingAs($this->leader)->post(route('document-category.request-form.template', $jd), [])->assertSessionHasErrors('template');
        $this->actingAs($this->leader)->post(route('document-category.request-form.template', $jd), [
            'template' => UploadedFile::fake()->create('Template JD.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])->assertSessionHas('success');
        $jd->refresh();
        $this->assertSame('Template JD.docx', $jd->template_name);
        Storage::assertExists($jd->template_path);

        // Kategori bawaan langsung memakai kolom template; halaman menampilkan file dan pratinjaunya.
        $this->actingAs($this->leader)->get(route('document-category.request-form.edit', $jd))->assertOk()
            ->assertSee('Template JD.docx')->assertSee('Pratinjau')->assertSee('Template terisi');

        $path = $jd->template_path;
        $this->actingAs($this->leader)->post(route('document-category.request-form.template', $jd), ['remove' => '1'])->assertSessionHas('success');
        $this->assertNull($jd->fresh()->template_path);
        Storage::assertMissing($path);
    }

    public function test_copy_from_another_category_and_reset_to_defaults(): void
    {
        $sop = $this->customizeSop();
        $se = $this->category('SE');

        $this->actingAs($this->leader)->post(route('document-category.request-form.copy', $se), ['source' => $sop->id])->assertSessionHas('success');
        $this->assertSame($sop->requestFields->pluck('label')->all(), $se->requestFields()->pluck('label')->all());
        $this->assertSame(['Gudang', 'Toko', 'Kantor'], $se->requestFields()->where('type', 'choice')->sole()->options);

        $this->actingAs($this->leader)->delete(route('document-category.request-form.reset', $se))->assertSessionHas('success');
        $this->assertSame(0, $se->requestFields()->count());
        $this->assertFalse(DocumentRequestForm::isCustomized($se->fresh()));
    }

    public function test_job_title_and_supervisor_come_from_the_matching_employee(): void
    {
        $boss = User::factory()->staff()->create(['nama_lengkap' => 'PAK ATASAN']);
        $employee = User::factory()->staff()->create(['email' => 'budi@mediaselular.com', 'approval_id' => $boss->id]);

        $ik = $this->category('IK');
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Supaya penerimaan barang seragam.']))->assertSessionHasNoErrors();

        $request = DocumentRequest::sole();
        $this->assertSame('PAK ATASAN', $request->atasan);
        $this->assertSame($employee->jabatan?->name, $request->jabatan);

        // Pemohon yang tidak dikenali: kosong, tanpa error.
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Supaya penerimaan barang seragam.'], [
            'email' => 'tamu@lain.com', 'whatsapp' => '089999999999',
        ]))->assertSessionHasNoErrors();
        $this->assertNull(DocumentRequest::latest('id')->first()->atasan);
    }
}
