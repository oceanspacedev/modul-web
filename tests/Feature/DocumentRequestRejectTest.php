<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tim OD menolak pengajuan dari Permintaan Masuk: alasan wajib, pemohon dikabari, dan dokumen yang ditolak tidak lagi
 * dihitung sebagai pekerjaan berjalan. Dokumen yang ditolak atau dibatalkan dibuka kembali dari Permintaan Masuk juga.
 */
class DocumentRequestRejectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        Storage::fake();
    }

    private function member(string $access, string $name): User
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => $name]);
        $user->assignRole($access);

        return $user->fresh();
    }

    private function submit(): DocumentRequest
    {
        $this->post(route('document-request.store'), [
            'kategori' => DocumentCategory::where('code', 'IK')->value('id'),
            'nama' => 'Budi Pemohon',
            'divisi' => 'General Affair Aset',
            'departemen' => 'Warehouse',
            'jabatan' => 'Leader',
            'whatsapp' => '0812-3456-7890',
            'email' => 'budi@example.com',
            'badan_usaha' => 'TEST AREA',
            'proses' => [
                ['judul' => 'Penerimaan barang', 'tujuan' => 'Supaya penerimaan barang seragam di semua gudang.', 'prioritas' => 'High'],
                ['judul' => 'Retur barang', 'tujuan' => 'Supaya retur barang tercatat dengan cara yang sama.', 'prioritas' => 'Medium'],
            ],
            'obs_tanggal_1' => '2026-11-20',
            'idempotency_key' => 'kunci-tolak',
        ])->assertRedirect();

        return DocumentRequest::sole();
    }

    public function test_rejecting_a_whole_request_needs_a_reason_and_tells_the_requester(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $request = $this->submit();
        $all = $request->processes()->pluck('id')->all();

        $this->actingAs($leader)->get(route('od-report.requests.show', $request))->assertOk()->assertSee('Tolak pengajuan');

        // Tanpa alasan, atau tanpa dokumen yang dicentang, tidak ada yang berubah.
        $this->actingAs($leader)->post(route('od-report.requests.reject', $request), ['alasan' => '', 'dokumen' => $all])
            ->assertSessionHasErrorsIn('reject', ['alasan']);
        $this->actingAs($leader)->post(route('od-report.requests.reject', $request), ['alasan' => 'Dokumen ini sudah ada.'])
            ->assertSessionHasErrorsIn('reject', ['dokumen' => 'Pilih minimal satu dokumen yang ditolak.']);
        $this->assertSame('Pengajuan diterima', $request->fresh()->load('processes.status')->stage());

        // Dialog terbuka lagi dengan pesan itu dan tanpa centang (bukan kembali tercentang semua).
        $show = route('od-report.requests.show', $request);
        $this->assertMatchesRegularExpression('/name="dokumen\[\]" value="\d+"\s+checked/', $this->actingAs($leader)->get($show)->getContent());
        $html = $this->actingAs($leader)->from($show)->followingRedirects()
            ->post(route('od-report.requests.reject', $request), ['alasan' => 'Dokumen ini sudah ada.'])
            ->assertOk()->assertSee('Pilih minimal satu dokumen yang ditolak.')->assertSee("\$('#rejectRequest').modal('show')", false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="dokumen\[\]" value="\d+"\s+checked/', $html);

        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        $sentBefore = count(Http::recorded());

        $this->actingAs($leader)->post(route('od-report.requests.reject', $request), ['alasan' => 'Dokumen ini sudah ada.', 'dokumen' => $all])
            ->assertRedirect(route('od-report.requests.show', $request))->assertSessionHas('success');

        $request = $request->fresh()->load('processes.status');
        $this->assertSame(OdDocument::STAGE_REJECTED, $request->stage());
        $this->assertSame(0, $request->progress());
        foreach ($request->processes as $process) {
            $this->assertTrue($process->isRejected());
            $this->assertSame(OdDocument::STAGE_REJECTED, $process->publicStage());
            $this->assertSame('Dokumen ini sudah ada.', $process->reject_reason);
        }
        $this->assertSame(2, $request->histories()->where('status', OdDocument::STAGE_REJECTED)->count());

        // Satu pesan WhatsApp untuk semua dokumen yang ditolak, berisi alasannya.
        $messages = collect(Http::recorded())->slice($sentBefore)->map(fn (array $pair) => $pair[0])->values();
        $this->assertCount(1, $messages);
        $this->assertTrue($messages->contains(fn (HttpRequest $sent) => str_contains($sent->body(), 'Dokumen ini sudah ada.') && str_contains($sent->body(), 'Retur barang')));

        // Pemohon melihat status dan alasannya; tim OD melihatnya di daftar dan detail.
        $this->get(route('document-request.track', ['kode' => $request->code]))->assertOk()
            ->assertSee('Ditolak')->assertSee('Dokumen ini sudah ada.');
        $this->actingAs($leader)->get(route('od-report.requests.index', ['tahap' => OdDocument::STAGE_REJECTED]))->assertOk()->assertSee($request->code);
        $this->actingAs($leader)->get(route('od-report.requests.show', $request))->assertOk()
            ->assertSee('Dokumen ini sudah ada.')->assertDontSee('Tolak pengajuan');

        // Sudah ditolak semua: tidak ada lagi yang bisa ditolak.
        $this->actingAs($leader)->post(route('od-report.requests.reject', $request), ['alasan' => 'Lagi', 'dokumen' => $all])->assertSessionHas('error');
    }

    public function test_one_document_can_be_rejected_and_reopened_while_the_rest_keeps_running(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $request = $this->submit();
        [$first, $second] = $request->processes()->get()->all();

        $this->actingAs($leader)->post(route('od-report.requests.reject', $request), ['alasan' => 'Cukup satu dokumen.', 'dokumen' => [$second->id]])
            ->assertSessionHas('success');

        $request = $request->fresh()->load('processes.status');
        $this->assertFalse($first->fresh()->isRejected());
        $this->assertTrue($second->fresh()->isRejected());
        $this->assertSame('Pengajuan diterima', $request->stage());

        // Yang masih berjalan tidak bisa dibuka kembali.
        $this->actingAs($leader)->post(route('od-report.requests.reopen', [$request, $first]))->assertSessionHas('error');

        // Dibuka kembali dari Permintaan Masuk; pemohon dikabari dan riwayatnya tercatat.
        $this->actingAs($leader)->get(route('od-report.requests.show', $request))->assertOk()
            ->assertSee(route('od-report.requests.reopen', [$request, $second]), false)
            ->assertDontSee(route('od-report.requests.reopen', [$request, $first]), false);
        $sentBefore = count(Http::recorded());
        $this->actingAs($leader)->post(route('od-report.requests.reopen', [$request, $second]))
            ->assertRedirect(route('od-report.requests.show', $request))->assertSessionHas('success');

        $second->refresh();
        $this->assertFalse($second->isRejected());
        $this->assertTrue($second->status->isOpen());
        $this->assertNull($second->reject_reason);
        $this->assertSame('Pengajuan diterima', $second->publicStage());
        $this->assertSame(1, $request->histories()->where('od_document_id', $second->id)->where('status', 'Pengajuan diterima')->count());
        $messages = collect(Http::recorded())->slice($sentBefore)->map(fn (array $pair) => $pair[0]);
        $this->assertTrue($messages->contains(fn (HttpRequest $sent) => str_contains($sent->body(), 'Retur barang') && str_contains($sent->body(), 'Pengajuan diterima')));
    }

    public function test_cancelled_documents_reopen_only_by_their_pic_and_within_their_request(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $other = $this->member(Role::OD_STAFF, 'STAFF LAIN');
        DocumentCategory::where('code', 'IK')->sole()->pics()->sync([$staff->id]);
        $request = $this->submit();
        $first = $request->processes()->first();
        $cancel = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_CANCEL);
        OdDocument::whereKey($first->id)->update(['od_document_status_id' => $cancel->id]);

        // Dibatalkan (bukan ditolak) juga bisa dibuka kembali, dan halamannya menandainya.
        $this->actingAs($staff)->get(route('od-report.requests.show', $request))->assertOk()
            ->assertSee('Dibatalkan.')->assertSee(route('od-report.requests.reopen', [$request, $first]), false);

        // Staff lain tidak melihat pengajuannya; dokumen dari pengajuan lain tidak dicocokkan.
        $this->actingAs($other)->post(route('od-report.requests.reopen', [$request, $first]))->assertRedirect();
        $this->assertTrue($first->fresh()->status->isCancel());
        $manual = OdDocument::create([
            'title' => 'SOP Manual', 'jenis' => 'SOP', 'pic_user_id' => $staff->id, 'submitted_at' => today(), 'month' => '2026-11',
            'od_document_status_id' => $cancel->id,
        ]);
        $this->actingAs($staff)->post(route('od-report.requests.reopen', [$request, $manual]))->assertNotFound();

        $this->actingAs($staff)->post(route('od-report.requests.reopen', [$request, $first]))->assertSessionHas('success');
        $this->assertTrue($first->fresh()->status->isOpen());
    }

    public function test_staff_can_only_reject_their_own_documents_and_released_ones_stay(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $other = $this->member(Role::OD_STAFF, 'STAFF LAIN');
        DocumentCategory::where('code', 'IK')->sole()->pics()->sync([$staff->id]);
        $request = $this->submit();
        [$first, $second] = $request->processes()->get()->all();
        $all = [$first->id, $second->id];

        // Staff lain tidak melihat pengajuannya, jadi tidak bisa menolak.
        $this->actingAs($other)->post(route('od-report.requests.reject', $request), ['alasan' => 'Bukan bagian saya', 'dokumen' => $all])->assertRedirect();
        $this->assertFalse($first->fresh()->isRejected());

        // Dokumen yang PIC-nya orang lain dan dokumen yang sudah rilis tidak ikut ditolak.
        $second->update(['pic_user_id' => $other->id]);
        $this->actingAs($staff)->post(route('od-report.requests.reject', $request), ['alasan' => 'Tidak sesuai kebutuhan.', 'dokumen' => $all])->assertSessionHas('success');
        $this->assertTrue($first->fresh()->isRejected());
        $this->assertFalse($second->fresh()->isRejected());

        $done = OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE);
        OdDocument::whereKey($second->id)->update(['stage' => OdDocument::STAGE_DONE, 'od_document_status_id' => $done->id]);
        $this->actingAs($other)->post(route('od-report.requests.reject', $request), ['alasan' => 'Terlambat', 'dokumen' => $all])->assertSessionHas('error');
        $this->assertFalse($second->fresh()->isRejected());
    }
}
