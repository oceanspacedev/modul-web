<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kategori Dokumen: data master jenis dokumen dan tahapannya, dipakai form Permintaan Dokumen dan tim OD.
 */
class DocumentCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        Storage::fake();
    }

    private function member(string $access, string $name = 'Anggota OD'): User
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => $name]);
        $user->assignRole($access);

        return $user->fresh();
    }

    private function category(string $code): DocumentCategory
    {
        return DocumentCategory::where('code', $code)->with('stages')->sole();
    }

    /**
     * Isi form ubah kategori dari data yang ada, dengan perubahan.
     *
     * @return array<string, mixed>
     */
    private function form(DocumentCategory $category, array $overrides = []): array
    {
        return [
            'code' => $category->code,
            'name' => $category->name,
            'description' => $category->description,
            'needs_observation' => $category->needs_observation ? '1' : null,
            'is_active' => $category->is_active ? '1' : null,
            'pic_user_ids' => $category->pics()->pluck('users.id')->all(),
            'sort' => $category->sort,
            'stages' => $category->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->all(),
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function requestPayload(string $code, array $overrides = []): array
    {
        return [
            'kategori' => DocumentCategory::where('code', $code)->value('id'),
            'nama' => 'Budi Pemohon',
            'divisi' => 'Gudang',
            'departemen' => 'Warehouse',
            'jabatan' => 'Leader',
            'whatsapp' => '081234567890',
            'email' => 'budi@example.com',
            'badan_usaha' => 'TEST AREA',
            'proses' => [['judul' => 'Admin Gudang', 'tujuan' => 'Uraian tugas admin gudang belum ada.', 'prioritas' => 'High']],
            ...$overrides,
        ];
    }

    public function test_default_categories_are_seeded_with_their_stages(): void
    {
        $this->assertSame(['SOP', 'SE', 'MEMO', 'IK', 'JD', 'Dokumen Lainnya'], DocumentCategory::ordered()->pluck('code')->all());

        $ik = $this->category('IK');
        $this->assertTrue($ik->needs_observation);
        $this->assertCount(8, $ik->stages);
        $this->assertSame('Release', $ik->finalStage());
        $this->assertSame(['Diajukan', 'Drafting', 'Proses review PIC', 'Proses review OD Leader', 'Proses Esign', 'Release'], $this->category('JD')->stageNames());
    }

    public function test_only_od_leader_manages_categories(): void
    {
        $staff = $this->member(Role::OD_STAFF);
        $leader = $this->member(Role::OD_LEADER);

        $this->actingAs($staff)->get(route('document-category.index'))->assertRedirect();
        $this->actingAs($staff)->post(route('document-category.store'), ['code' => 'BA', 'name' => 'Berita Acara'])->assertRedirect();
        $this->assertDatabaseMissing('document_categories', ['code' => 'BA']);

        $this->actingAs($leader)->get(route('document-category.index'))->assertOk()->assertSee('Instruksi Kerja')->assertSee('Tambah Kategori');
        $this->actingAs($leader)->get(route('document-category.index', ['search' => 'job']))->assertOk()
            ->assertSee('Job Description')->assertDontSee('Instruksi Kerja');
        // Menu ada di grup Layanan, hanya untuk Leader.
        $this->actingAs($leader)->get(route('document-request.mine'))->assertSee('Kategori Dokumen');
        $this->actingAs($staff)->get(route('document-request.mine'))->assertDontSee('Kategori Dokumen');
    }

    public function test_leader_attaches_an_example_file_that_requesters_can_open(): void
    {
        $leader = $this->member(Role::OD_LEADER);
        $jd = $this->category('JD');
        $ik = $this->category('IK');

        // IK punya contoh bawaan; JD belum punya contoh.
        $this->get(route('document-request.create'))->assertOk()
            ->assertSee(route('document-request.example', $ik))->assertDontSee(route('document-request.example', $jd));
        $this->get(route('document-request.example', $jd))->assertNotFound();
        $this->get(route('document-request.example', $ik))->assertOk()->assertSee('contoh-ik.pdf');

        $this->actingAs($leader)->put(route('document-category.update', $jd), $this->form($jd, ['example' => UploadedFile::fake()->create('virus.exe', 10)]))
            ->assertSessionHasErrors('example');

        $this->actingAs($leader)->put(route('document-category.update', $jd), $this->form($jd, ['example' => UploadedFile::fake()->create('Contoh JD.pdf', 50, 'application/pdf')]))
            ->assertSessionHas('success');
        $jd->refresh();
        $this->assertSame('Contoh JD.pdf', $jd->example_name);
        Storage::assertExists($jd->example_path);
        $this->actingAs($leader)->get(route('document-category.index'))->assertSee('fa-paperclip', false);

        auth()->logout();
        $this->get(route('document-request.create'))->assertSee(route('document-request.example', $jd));
        $this->get(route('document-request.example', $jd))->assertOk()->assertSee('Contoh Dokumen JD')->assertSee(route('document-request.example-file', $jd));
        $this->get(route('document-request.example-file', $jd))->assertRedirectContains($jd->example_path);

        // Ganti file: file lama dihapus. Simpan tanpa file: contoh tetap.
        $old = $jd->example_path;
        $this->actingAs($leader)->put(route('document-category.update', $jd), $this->form($jd, ['example' => UploadedFile::fake()->create('jd.docx', 20)]));
        Storage::assertMissing($old);
        $this->actingAs($leader)->put(route('document-category.update', $jd->fresh()), $this->form($jd->fresh()));
        $jd->refresh();
        $this->assertSame('jd.docx', $jd->example_name);
        $this->get(route('document-request.example', $jd))->assertSee('Unduh contoh');

        // Hapus contoh.
        $path = $jd->example_path;
        $this->actingAs($leader)->put(route('document-category.update', $jd), $this->form($jd, ['remove_example' => '1']));
        Storage::assertMissing($path);
        $this->assertNull($jd->fresh()->example_path);
        $this->get(route('document-request.example-file', $jd))->assertNotFound();
    }

    public function test_leader_adds_category_and_edits_its_stages(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');

        $this->actingAs($leader)->post(route('document-category.store'), ['code' => 'BA', 'name' => 'Berita Acara'])
            ->assertRedirect(route('document-category.edit', DocumentCategory::where('code', 'BA')->sole()));
        $ba = $this->category('BA');
        $this->assertSame(array_keys(DocumentCategory::DEFAULT_STAGES), $ba->stageNames());

        $this->actingAs($leader)->get(route('document-category.edit', $ba))->assertOk()->assertSee('Drafting');

        $this->actingAs($leader)->put(route('document-category.update', $ba), $this->form($ba, [
            'pic_user_ids' => [$leader->id],
            'stages' => [
                ['name' => 'Diterima', 'description' => 'Pengajuan diterima.'],
                ['id' => $ba->stages->firstWhere('name', 'Drafting')->id, 'name' => 'Penyusunan'],
                ['name' => 'Selesai'],
            ],
        ]))->assertRedirect(route('document-category.edit', $ba))->assertSessionHas('success');

        $ba = $this->category('BA');
        $this->assertSame(['Diterima', 'Penyusunan', 'Selesai'], $ba->stageNames());
        $this->assertSame($leader->id, $ba->nextPic()->id);

        // Validasi: minimal 2 tahap, nama tidak kembar, "Dibatalkan" dipakai sistem.
        $this->actingAs($leader)->put(route('document-category.update', $ba), $this->form($ba, ['stages' => [['name' => 'Satu']]]))
            ->assertSessionHasErrors('stages');
        $this->actingAs($leader)->put(route('document-category.update', $ba), $this->form($ba, ['stages' => [['name' => 'Sama'], ['name' => 'sama']]]))
            ->assertSessionHasErrors('stages.1.name');
        $this->actingAs($leader)->put(route('document-category.update', $ba), $this->form($ba, ['stages' => [['name' => 'Awal'], ['name' => 'Dibatalkan']]]))
            ->assertSessionHasErrors('stages.1.name');

        // Kategori yang belum dipakai boleh dihapus.
        $this->actingAs($leader)->delete(route('document-category.destroy', $ba))->assertSessionHas('success');
        $this->assertModelMissing($ba);
    }

    public function test_request_for_category_without_observation_uses_its_code_pic_and_the_request_statuses(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF JD');
        DocumentCategory::where('code', 'JD')->sole()->pics()->sync([$staff->id]);

        $this->get(route('document-request.create', ['kategori' => 'jd']))->assertOk()->assertSee('Job Description');

        // JD tidak butuh observasi, jadi tanggal observasi boleh kosong.
        $this->post(route('document-request.store'), $this->requestPayload('JD'))->assertRedirect();

        $request = DocumentRequest::sole();
        $this->assertStringStartsWith('JD-20261118-', $request->code);
        $this->assertMatchesRegularExpression(DocumentRequest::CODE_PATTERN, $request->code);
        $this->assertNull($request->obs_tanggal_1);

        $document = $request->processes()->sole();
        $this->assertSame('JD', $document->jenis);
        $this->assertSame(OdDocument::STAGE_RECEIVED, $document->stage);
        $this->assertSame($staff->id, $document->pic_user_id);

        $this->get(route('document-request.track', ['kode' => $request->code]))->assertOk()
            ->assertSee('Job Description')->assertDontSee('Dijadwalkan observasi');

        // IK tetap wajib tanggal observasi.
        $this->post(route('document-request.store'), $this->requestPayload('IK', ['idempotency_key' => 'ik-1']))->assertSessionHasErrors('obs_tanggal_1');

        // Permintaan memakai tiga status tetap: tahapan kategori ditolak, Selesai menutup dokumen.
        $leader = $this->member(Role::OD_LEADER);
        $form = fn (string $stage) => [
            'updated_at' => $request->fresh()->updated_at->toIso8601String(),
            'proses' => [$document->id => ['stage' => $stage, 'file' => UploadedFile::fake()->create('jd.pdf', 50, 'application/pdf')]],
        ];
        $this->actingAs($leader)->put(route('od-report.requests.update', $request), $form('Release'))->assertSessionHasErrors('proses.'.$document->id.'.stage');
        $this->actingAs($leader)->put(route('od-report.requests.update', $request), $form(OdDocument::STAGE_DONE))->assertSessionHas('success');
        $this->assertTrue($document->fresh()->status->isDone());
        $this->assertSame(100, $request->fresh()->load('category.stages', 'processes.status')->progress());
    }

    public function test_category_with_several_pics_assigns_new_requests_in_turn(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $rizal = $this->member(Role::OD_STAFF, 'Rizal');
        $sekar = $this->member(Role::OD_STAFF, 'Sekar');
        $lainnya = $this->category('Dokumen Lainnya');

        $this->actingAs($leader)->put(route('document-category.update', $lainnya), $this->form($lainnya, ['pic_user_ids' => [$sekar->id, $rizal->id]]))
            ->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$rizal->id, $sekar->id], $lainnya->pics()->pluck('users.id')->all());
        $this->actingAs($leader)->get(route('document-category.index'))->assertOk()->assertSee('Rizal, Sekar');
        $this->actingAs($leader)->get(route('document-category.edit', $lainnya))->assertOk()
            ->assertSee('id="pic-'.$rizal->id.'" name="pic_user_ids[]" value="'.$rizal->id.'" checked', false);
        auth()->logout();

        $submit = function (string $key, int $count = 1): DocumentRequest {
            $processes = array_map(fn ($i) => ['judul' => "Dokumen {$key} {$i}", 'tujuan' => 'Perlu dokumen baru.', 'prioritas' => 'High'], range(1, $count));
            $this->post(route('document-request.store'), $this->requestPayload('Dokumen Lainnya', ['idempotency_key' => $key, 'proses' => $processes]))->assertRedirect();

            return DocumentRequest::where('idempotency_key', $key)->sole();
        };

        // Beban sama (nol): yang belum pernah dapat duluan, urut nama. Satu pengajuan = satu PIC untuk semua prosesnya.
        $first = $submit('lain-1', 2);
        $this->assertSame([$rizal->id], $first->processes()->pluck('pic_user_id')->unique()->values()->all());

        // Rizal sudah memegang 2 dokumen berjalan, jadi berikutnya ke Sekar, lalu tetap ke Sekar sampai bebannya sama.
        $this->assertSame($sekar->id, $submit('lain-2')->processes()->value('pic_user_id'));
        $this->assertSame($sekar->id, $submit('lain-3')->processes()->value('pic_user_id'));

        // Beban sama lagi (2-2): giliran yang paling lama tidak dapat pengajuan, yaitu Rizal.
        $this->assertSame($rizal->id, $submit('lain-4')->processes()->value('pic_user_id'));

        // Dokumen yang selesai tidak dihitung sebagai beban.
        OdDocument::where('pic_user_id', $rizal->id)->update(['od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE)->id]);
        $this->assertSame($rizal->id, $submit('lain-5')->processes()->value('pic_user_id'));

        // PIC yang kehilangan akses OD Report dilewati.
        $rizal->syncRoles([Role::USER]);
        $this->assertSame($sekar->id, $submit('lain-6')->processes()->value('pic_user_id'));
    }

    public function test_od_report_documents_do_not_count_as_request_load(): void
    {
        $rizal = $this->member(Role::OD_STAFF, 'Rizal');
        $sekar = $this->member(Role::OD_STAFF, 'Sekar');
        $lainnya = $this->category('Dokumen Lainnya');
        $lainnya->pics()->sync([$rizal->id, $sekar->id]);

        // Rizal sedang mengerjakan banyak dokumen OD Report miliknya sendiri (bukan dari pengajuan).
        foreach (range(1, 5) as $i) {
            OdDocument::create([
                'title' => "SOP OD Report {$i}", 'jenis' => 'SOP', 'pic_user_id' => $rizal->id, 'submitted_at' => today(), 'month' => today()->format('Y-m'),
                'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
            ]);
        }

        $submit = function (string $key): int {
            $this->post(route('document-request.store'), $this->requestPayload('Dokumen Lainnya', [
                'idempotency_key' => $key, 'proses' => [['judul' => "Dokumen {$key}", 'tujuan' => 'Perlu dokumen baru.', 'prioritas' => 'High']],
            ]))->assertRedirect();

            return (int) DocumentRequest::where('idempotency_key', $key)->sole()->processes()->value('pic_user_id');
        };

        // Giliran hanya melihat pengajuan: keduanya belum memegang satu pun, jadi tetap bergantian dari Rizal.
        $this->assertSame($rizal->id, $submit('giliran-1'));
        $this->assertSame($sekar->id, $submit('giliran-2'));
        $this->assertSame($rizal->id, $submit('giliran-3'));
        $this->assertSame($sekar->id, $submit('giliran-4'));
    }

    public function test_default_pic_migration_fills_only_what_is_still_empty(): void
    {
        $migration = require database_path('migrations/2026_12_13_120000_assign_default_pics_to_document_categories.php');

        // Tanpa kedua akun tim OD (instalasi baru, tes): tidak ada yang berubah.
        $migration->up();
        $this->assertSame(0, DB::table('document_category_pics')->count());

        $rizal = $this->member(Role::OD_STAFF, 'Rizal');
        $rizal->update(['username' => 'rizalhamdi']);
        $sekar = $this->member(Role::OD_LEADER, 'Sekar');
        $sekar->update(['username' => 'sekarayuningsrikandi']);

        // Pengajuan lama tanpa PIC di tiga kategori, dan satu yang sudah diberi PIC oleh leader.
        $this->post(route('document-request.store'), $this->requestPayload('Dokumen Lainnya', ['idempotency_key' => 'lama-1']))->assertRedirect();
        $shared = DocumentRequest::where('idempotency_key', 'lama-1')->sole()->processes()->sole();
        $this->assertNull($shared->pic_user_id);
        $old = fn (string $code, ?int $picId = null) => tap($shared->replicate()->forceFill(['jenis' => $code, 'pic_user_id' => $picId, 'title' => "Lama {$code}"]))->save();
        $ik = $old('IK');
        $se = $old('SE');
        $seTaken = $old('SE', $rizal->id);
        // Kategori SOP sudah diatur sendiri dari halaman Kategori Dokumen.
        $this->category('SOP')->pics()->sync([$rizal->id]);

        $migration->up();

        $pics = fn (string $code) => $this->category($code)->pics()->pluck('users.id')->sort()->values()->all();
        $this->assertSame([$rizal->id], $pics('JD'));
        $this->assertSame([$rizal->id], $pics('IK'));
        $this->assertSame([$sekar->id], $pics('SE'));
        $this->assertSame([$sekar->id], $pics('MEMO'));
        $this->assertSame([$rizal->id], $pics('SOP'), 'Kategori yang sudah diatur tidak ditimpa.');
        $this->assertEqualsCanonicalizing([$rizal->id, $sekar->id], $pics('Dokumen Lainnya'));

        $this->assertSame($rizal->id, $ik->fresh()->pic_user_id);
        $this->assertSame($sekar->id, $se->fresh()->pic_user_id);
        $this->assertSame($rizal->id, $seTaken->fresh()->pic_user_id, 'Dokumen yang sudah ber-PIC tidak dipindahkan.');
        $this->assertNull($shared->fresh()->pic_user_id, 'Kategori ber-PIC dua orang dibagi leader, bukan migrasi.');

        // Setelahnya staff melihat pengajuan miliknya, dan pengajuan baru langsung masuk ke PIC kategorinya.
        $this->assertSame(1, DocumentRequest::query()->visibleTo($rizal)->count());
        $this->assertSame($rizal->id, $this->category('IK')->nextPic()->id);
        $this->assertSame($sekar->id, $this->category('MEMO')->nextPic()->id);

        // Dijalankan lagi (atau setelah tim mengubah PIC): tidak ada yang ditambah atau ditimpa.
        $this->category('JD')->pics()->sync([$sekar->id]);
        $migration->up();
        $this->assertSame([$sekar->id], $pics('JD'));
        $this->assertSame(7, DB::table('document_category_pics')->count());
    }

    public function test_a_category_used_only_by_builder_drafts_is_locked_and_says_so(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $used = DocumentCategory::create(['code' => 'BA', 'name' => 'Berita Acara', 'is_active' => true, 'sort' => 99]);
        $fresh = DocumentCategory::create(['code' => 'SPK', 'name' => 'Surat Perintah Kerja', 'is_active' => true, 'sort' => 98]);
        DocumentDraft::create(['document_category_id' => $used->id, 'user_id' => $leader->id, 'title' => 'Berita Acara Serah Terima']);

        // Draf Dokumen Builder ikut dihitung di kolom "Dipakai", jadi tombol Hapus tidak menjanjikan hal yang ditolak.
        $index = $this->actingAs($leader)->get(route('document-category.index'))->assertOk()->getContent();
        $this->assertStringContainsString('1 draf builder', $index);
        $this->assertSame(1, preg_match('/<button type="submit"[^>]*disabled[^>]*title="Sudah dipakai \(1 draf builder\), nonaktifkan saja"/', $index));

        $this->actingAs($leader)->delete(route('document-category.destroy', $used))
            ->assertSessionHas('error', 'Kategori BA sudah dipakai (1 draf builder) sehingga tidak bisa dihapus. Nonaktifkan saja supaya tidak muncul di form.');
        $this->assertModelExists($used);

        // Kategori yang benar-benar belum dipakai tetap bisa dihapus.
        $this->actingAs($leader)->delete(route('document-category.destroy', $fresh))->assertSessionHas('success');
        $this->assertModelMissing($fresh);
    }

    public function test_inactive_category_is_hidden_and_rejected(): void
    {
        DocumentCategory::where('code', 'MEMO')->update(['is_active' => false]);

        $this->get(route('document-request.create'))->assertOk()->assertDontSee('Memo Internal');
        $this->post(route('document-request.store'), $this->requestPayload('MEMO'))->assertSessionHasErrors('kategori');
        $this->assertSame(0, DocumentRequest::count());
    }

    public function test_category_stages_only_move_manual_documents_and_used_codes_are_locked(): void
    {
        $leader = $this->member(Role::OD_LEADER);
        $this->post(route('document-request.store'), $this->requestPayload('JD'));
        $fromRequest = OdDocument::sole();
        $manual = OdDocument::create([
            'title' => 'JD manual', 'jenis' => 'JD', 'stage' => 'Diajukan', 'submitted_at' => today(), 'month' => '2026-11',
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
        ]);
        $jd = $this->category('JD');

        // Ganti nama tahap "Diajukan": dokumen manual di tahap itu ikut berganti, dokumen dari permintaan tetap memakai
        // status permintaan.
        $renamed = $this->form($jd);
        $renamed['stages'][0]['name'] = 'Diterima';
        $this->actingAs($leader)->put(route('document-category.update', $jd), $renamed)->assertSessionHas('success');
        $this->assertSame('Diterima', $manual->fresh()->stage);
        $this->assertSame(OdDocument::STAGE_RECEIVED, $fromRequest->fresh()->stage);

        // Form hanya berisi judul: penjelasan tahap yang tidak diganti nama tetap ada, yang diganti nama dikosongkan.
        $jd = $this->category('JD');
        $this->assertNull($jd->stageDescription('Diterima'));
        $this->assertSame(DocumentCategory::DEFAULT_STAGES['Drafting'], $jd->stageDescription('Drafting'));

        // Tahap yang masih dipakai dokumen manual tidak bisa dihapus, kode yang sudah dipakai tidak bisa diubah.
        $withoutFirst = $this->form($jd);
        array_shift($withoutFirst['stages']);
        $this->actingAs($leader)->put(route('document-category.update', $jd), $withoutFirst)->assertSessionHasErrors('stages');
        $this->actingAs($leader)->put(route('document-category.update', $jd), $this->form($jd, ['code' => 'JOBDESC']))->assertSessionHasErrors('code');
        $this->assertSame('JD', $jd->fresh()->code);

        $this->actingAs($leader)->delete(route('document-category.destroy', $jd))->assertSessionHas('error');
        $this->assertModelExists($jd);

        // Menambah tahap terakhir tidak mengubah dokumen dari permintaan yang sudah selesai.
        $fromRequest->update(['stage' => OdDocument::STAGE_DONE, 'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE)->id]);
        $appended = $this->form($this->category('JD'));
        $appended['stages'][] = ['name' => 'Diarsipkan'];
        $this->actingAs($leader)->put(route('document-category.update', $jd), $appended)->assertSessionHas('success');
        $this->assertSame(OdDocument::STAGE_DONE, $fromRequest->fresh()->stage);
    }
}
