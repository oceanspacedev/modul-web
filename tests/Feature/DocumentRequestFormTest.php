<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\DocumentRequest;
use App\Models\DocumentRequestField;
use App\Models\OdDocument;
use App\Models\OdDocumentAttachment;
use App\Models\Role;
use App\Models\User;
use App\Services\Helpdesk\FormSchema;
use App\Support\DocumentRequestForm;
use App\Support\DocumentRequestRules;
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
        User::factory()->staff()->create(['email' => 'budi@mediaselular.com', 'approval_id' => $boss->id]);

        $ik = $this->category('IK');
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Supaya penerimaan barang seragam.']))->assertSessionHasNoErrors();

        $request = DocumentRequest::sole();
        $this->assertSame('PAK ATASAN', $request->atasan);
        // Role karyawan diterjemahkan ke istilah form (STAFF menjadi Staff).
        $this->assertSame('Staff', $request->jabatan);

        // Pemohon yang tidak dikenali: kosong, tanpa error.
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Supaya penerimaan barang seragam.'], [
            'email' => 'tamu@lain.com', 'whatsapp' => '089999999999',
        ]))->assertSessionHasNoErrors();
        $this->assertNull(DocumentRequest::latest('id')->first()->atasan);
    }

    public function test_reserved_and_unknown_keys_are_rejected_and_core_rules_always_win(): void
    {
        $sop = $this->category('SOP');
        $update = fn (array $fields) => $this->actingAs($this->leader)->put(route('document-category.request-form.update', $sop), ['fields' => $fields]);

        foreach (['judul', 'prioritas', 'bebas', 'f_SHORT', 'kategori'] as $key) {
            $update([['key' => $key, 'type' => 'text', 'label' => 'Coba '.$key]])->assertSessionHasErrors('fields.0.key');
        }
        $this->assertSame(0, $sop->requestFields()->count());

        // Data lama yang terlanjur memakai kunci inti diabaikan; judul dan prioritas tetap divalidasi aturan tetap.
        $sop->requestFields()->create(['key' => 'prioritas', 'type' => 'text', 'label' => 'Prioritas palsu', 'sort' => 1]);
        $sop->requestFields()->create(['key' => 'tujuan', 'type' => 'textarea', 'label' => 'Uraian', 'required' => true, 'sort' => 2]);
        $sop->refresh();
        $this->assertSame(['tujuan'], DocumentRequestForm::fields($sop)->pluck('key')->all());
        $this->post(route('document-request.store'), $this->payload($sop, ['tujuan' => 'Uraian cukup panjang.', 'prioritas' => 'Sangat penting']))
            ->assertSessionHasErrors('proses.0.prioritas');
    }

    public function test_copy_from_a_default_form_and_from_itself(): void
    {
        $se = $this->category('SE');
        $ik = $this->category('IK');

        // Sumber masih memakai kolom bawaan (belum pernah diatur).
        $this->actingAs($this->leader)->post(route('document-category.request-form.copy', $se), ['source' => $ik->id])->assertSessionHas('success');
        $this->assertSame(['tujuan', 'sistem', 'lampiran'], $se->requestFields()->pluck('key')->all());
        $this->assertFalse((bool) $se->requestFields()->where('key', 'lampiran')->value('show_template'));

        // Menyalin dari dirinya sendiri ditolak, form tidak berubah.
        $this->actingAs($this->leader)->post(route('document-category.request-form.copy', $se), ['source' => $se->id])->assertSessionHasErrors('source');
        $this->assertSame(3, $se->requestFields()->count());

        // Template: tanpa file dan tanpa hapus ditolak dengan pesan, bukan error.
        $this->actingAs($this->leader)->post(route('document-category.request-form.template', $se), ['remove' => '0'])->assertSessionHasErrors('template');
    }

    public function test_choice_values_are_compared_exactly_and_long_options_are_rejected(): void
    {
        $sop = $this->category('SOP');
        $update = fn (array $fields) => $this->actingAs($this->leader)->put(route('document-category.request-form.update', $sop), ['fields' => $fields]);

        $update([['key' => '', 'type' => 'choice', 'label' => 'Lokasi', 'options' => "Gudang\n".str_repeat('x', 201)]])->assertSessionHasErrors('fields');
        $update([['key' => 'jenis_pengajuan', 'type' => 'choice', 'label' => 'Keterangan', 'options' => "Baru\n".str_repeat('y', 51)]])->assertSessionHasErrors('fields');

        $update([
            ['key' => 'tujuan', 'type' => 'textarea', 'label' => 'Uraian', 'required' => '1', 'min_length' => 10],
            ['key' => '', 'type' => 'choice', 'label' => 'PIC Lokasi', 'required' => '1', 'options' => "Folder C:\\\nGudang"],
            ['key' => '', 'type' => 'date', 'label' => 'Tanggal Mulai'],
            ['key' => 'jenis_pengajuan', 'type' => 'choice', 'label' => 'Keterangan', 'options' => "Baru\nRevisi besar-besaran sekali"],
        ])->assertSessionHasNoErrors();
        [$lokasi, $tanggal] = $sop->requestFields()->whereNotIn('key', ['tujuan', 'jenis_pengajuan'])->orderBy('sort')->pluck('key')->all();

        // Pilihan berakhiran backslash tetap bisa dipilih; pesan memakai label apa adanya dan tanggal yang rapi.
        $this->post(route('document-request.store'), $this->payload($sop, ['tujuan' => 'Uraian cukup panjang.', $lokasi => 'Pasar', $tanggal => '31-12-2026']))
            ->assertSessionHasErrors(['proses.0.'.$lokasi => 'Pilihan PIC Lokasi tidak tersedia.', 'proses.0.'.$tanggal => 'Tanggal Mulai harus berupa tanggal yang valid.']);
        $this->post(route('document-request.store'), $this->payload($sop, [
            'tujuan' => 'Uraian cukup panjang.', $lokasi => 'Folder C:\\', 'jenis_pengajuan' => 'Revisi besar-besaran sekali',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Revisi besar-besaran sekali', OdDocument::sole()->jenis_pengajuan);
    }

    public function test_answers_keep_the_form_order_and_files_keep_their_label(): void
    {
        $sop = $this->customizeSop();
        [$pic, $lokasi, $foto] = $sop->requestFields->slice(1, 3)->pluck('key')->all();

        $this->post(route('document-request.store'), $this->payload($sop, [
            'tujuan' => 'Uraian cukup panjang.', $pic => 'Andi', $lokasi => 'Toko', $foto => [UploadedFile::fake()->image('a.jpg')],
        ]))->assertSessionHasNoErrors();
        $document = OdDocument::sole();

        // Disimpan sebagai daftar berurutan (urutan objek JSON diacak MySQL).
        $this->assertSame([$pic, $lokasi], array_column($document->answers, 'key'));
        $this->assertSame('Foto proses', $document->attachments()->sole()->field_label);

        // Setelah kolomnya dihapus, file tetap berlabel di Permintaan Masuk dan isian ikut ke konteks AI.
        $this->actingAs($this->leader)->delete(route('document-category.request-form.reset', $sop));
        $this->actingAs($this->leader)->get(route('od-report.requests.show', $document->documentRequest))->assertOk()->assertSee('Foto proses');
        $draft = new DocumentDraft;
        $draft->setRelation('odDocument', $document->load('documentRequest'));
        $this->assertSame("PIC yang diobservasi: Andi\nLokasi: Toko", $draft->requestContext()['Isian lain dari pemohon']);
    }

    public function test_total_upload_size_and_count_per_request_are_limited(): void
    {
        $ik = $this->category('IK');
        $limitMb = DocumentRequestRules::uploadLimitMb();
        $perFile = 20 * 1024;
        $count = intdiv($limitMb * 1024, $perFile) + 1;
        $processes = collect(range(0, intdiv($count - 1, 5)))->map(fn (int $i) => [
            'judul' => 'Dokumen '.$i, 'prioritas' => 'High', 'tujuan' => 'Uraian cukup panjang.',
            'lampiran' => array_map(fn ($n) => UploadedFile::fake()->create("f{$i}-{$n}.pdf", $perFile, 'application/pdf'), range(1, min(5, $count - $i * 5))),
        ])->all();

        $this->post(route('document-request.store'), [...$this->payload($ik, []), 'proses' => $processes])
            ->assertSessionHasErrors(['proses' => 'Total file dalam satu pengajuan maksimal '.$limitMb.' MB. Kurangi atau perkecil lampiran.']);
        $this->assertSame(0, DocumentRequest::count());

        // Kiriman di atas batas server kembali ke form dengan pesan, bukan halaman error.
        $this->withServerVariables(['CONTENT_LENGTH' => (string) (200 * 1048576)])->post(route('document-request.store'), [])
            ->assertRedirect(route('document-request.create', ['unggahan' => 'terlalu-besar']));
        $this->withServerVariables([])->get(route('document-request.create', ['unggahan' => 'terlalu-besar']))->assertSee('total file terlalu besar');
    }

    public function test_job_title_uses_form_terms_and_a_shared_phone_is_not_guessed(): void
    {
        $role = Role::firstOrCreate(['name' => 'TEAM LEADER', 'guard_name' => 'web']);
        $leader = User::factory()->staff()->create(['email' => 'lead@mediaselular.com']);
        $leader->syncRoles([$role]);

        $ik = $this->category('IK');
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Uraian cukup panjang.'], ['email' => 'LEAD@mediaselular.com']))->assertSessionHasNoErrors();
        $this->assertSame('Leader', DocumentRequest::sole()->jabatan);

        // Dua karyawan dengan nomor yang sama: tidak ada yang dipilih.
        $boss = User::factory()->staff()->create(['nama_lengkap' => 'PAK ATASAN']);
        User::factory()->staff()->create(['no_hp' => '081277778888', 'approval_id' => $boss->id]);
        User::factory()->staff()->create(['no_hp' => '6281277778888']);
        $this->post(route('document-request.store'), $this->payload($ik, ['tujuan' => 'Uraian cukup panjang.'], [
            'email' => 'tamu@lain.com', 'whatsapp' => '081277778888',
        ]))->assertSessionHasNoErrors();
        $this->assertNull(DocumentRequest::latest('id')->first()->atasan);
    }
}
