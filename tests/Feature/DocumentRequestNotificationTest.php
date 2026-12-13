<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\DocumentRequestRecipient;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WhatsApp saat Permintaan Dokumen dikirim: pemohon menerima kode lacak, pengelola menerima kabar pengajuan baru.
 */
class DocumentRequestNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        config(['services.whatsapp.token' => 'token-uji', 'services.whatsapp.url' => 'https://whatsapp.test']);
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
    }

    private function member(string $access): User
    {
        $user = User::factory()->staff()->create();
        $user->assignRole($access);

        return $user->fresh();
    }

    /** @return array<string, mixed> */
    private function payload(string $code = 'IK', array $overrides = []): array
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
            'proses' => [
                ['judul' => 'Penerimaan barang', 'tujuan' => 'Supaya penerimaan barang seragam.', 'prioritas' => 'High'],
                ['judul' => 'Retur barang', 'tujuan' => 'Alur retur sering berbeda.', 'prioritas' => 'Urgent'],
            ],
            'obs_tanggal_1' => '2026-11-20',
            'idempotency_key' => 'kunci-notif-1',
            ...$overrides,
        ];
    }

    /** @return array<string, string> nomor tujuan => teks pesan */
    private function sentMessages(): array
    {
        return Http::recorded()->mapWithKeys(fn (array $pair) => [
            $pair[0]['recipient']['value'] => $pair[0]['message']['text'],
        ])->all();
    }

    public function test_requester_gets_tracking_code_and_every_manager_gets_the_new_request(): void
    {
        DocumentRequestRecipient::create(['name' => 'Admin OD', 'whatsapp' => '6281111111111']);
        DocumentRequestRecipient::create(['name' => 'Leader OD', 'whatsapp' => '6282222222222']);

        $this->post(route('document-request.store'), $this->payload());
        $request = DocumentRequest::sole();
        $messages = $this->sentMessages();

        $this->assertCount(3, $messages);
        $this->assertStringContainsString("Kode lacak: *{$request->code}*", $messages['081234567890']);
        $this->assertStringContainsString('1. Penerimaan barang', $messages['081234567890']);
        $this->assertStringContainsString(route('document-request.track', ['kode' => $request->code]), $messages['081234567890']);

        foreach (['081111111111', '082222222222'] as $manager) {
            $this->assertStringContainsString("Pengajuan Dokumen Baru {$request->code}", $messages[$manager]);
            $this->assertStringContainsString('IK · Instruksi Kerja', $messages[$manager]);
            // Jabatan tidak lagi ditanyakan; pemohon tanpa data karyawan cukup departemennya.
            $this->assertStringContainsString('Budi Pemohon (Warehouse)', $messages[$manager]);
            $this->assertStringContainsString('2. Retur barang (Urgent)', $messages[$manager]);
            $this->assertStringContainsString('Observasi: Jumat, 20 November 2026', $messages[$manager]);
            $this->assertStringContainsString(route('od-report.requests.show', $request), $messages[$manager]);
        }

        // Kiriman ganda dengan kunci yang sama tidak mengirim pesan lagi.
        $this->post(route('document-request.store'), $this->payload());
        Http::assertSentCount(3);
    }

    public function test_managers_only_get_new_requests_of_their_categories(): void
    {
        $ids = DocumentCategory::pluck('id', 'code');
        $rizal = DocumentRequestRecipient::create(['name' => 'RIZAL', 'whatsapp' => '6288971717983']);
        $rizal->categories()->sync([$ids['IK'], $ids['JD'], $ids['Dokumen Lainnya']]);
        $sekar = DocumentRequestRecipient::create(['name' => 'SEKAR', 'whatsapp' => '6281380249801']);
        $sekar->categories()->sync([$ids['SE'], $ids['MEMO'], $ids['SOP'], $ids['Dokumen Lainnya']]);
        // Tanpa kategori = dikabari semua pengajuan.
        DocumentRequestRecipient::create(['name' => 'Leader OD', 'whatsapp' => '6282222222222']);

        $managersFor = function (string $code): array {
            $before = Http::recorded()->count();
            $this->post(route('document-request.store'), $this->payload($code, ['idempotency_key' => "kunci-{$code}"]))->assertRedirect();

            $numbers = Http::recorded()->slice($before)->map(fn (array $pair) => $pair[0]['recipient']['value'])
                ->reject(fn (string $number) => $number === '081234567890')->sort()->values()->all();

            return $numbers;
        };

        $this->assertSame(['082222222222', '088971717983'], $managersFor('IK'));
        $this->assertSame(['082222222222', '088971717983'], $managersFor('JD'));
        $this->assertSame(['081380249801', '082222222222'], $managersFor('SE'));
        $this->assertSame(['081380249801', '082222222222'], $managersFor('MEMO'));
        $this->assertSame(['081380249801', '082222222222'], $managersFor('SOP'));
        $this->assertSame(['081380249801', '082222222222', '088971717983'], $managersFor('Dokumen Lainnya'));
    }

    public function test_od_admin_number_is_used_when_no_manager_holds_the_category(): void
    {
        config(['od-report.admin_whatsapp' => '6289999999999']);
        DocumentRequestRecipient::create(['name' => 'SEKAR', 'whatsapp' => '6281380249801'])
            ->categories()->sync([DocumentCategory::where('code', 'SE')->value('id')]);

        $this->post(route('document-request.store'), $this->payload('JD'));

        $this->assertSame(['081234567890', '089999999999'], array_keys($this->sentMessages()));
    }

    public function test_leader_sets_the_categories_of_a_manager_number(): void
    {
        $leader = $this->member(Role::OD_LEADER);
        $ids = DocumentCategory::pluck('id', 'code');

        $this->actingAs($leader)->post(route('document-category.recipients.store'), [
            'recipient_name' => 'SEKAR', 'whatsapp' => '081380249801', 'category_ids' => [$ids['SE'], $ids['MEMO']],
        ])->assertSessionHas('success');
        $recipient = DocumentRequestRecipient::sole();
        $this->assertSame(['SE', 'MEMO'], $recipient->categories->pluck('code')->all());

        $this->actingAs($leader)->put(route('document-category.recipients.update', $recipient), ['category_ids' => [$ids['SOP'], $ids['SE'], $ids['MEMO']]])
            ->assertSessionHas('success');
        $this->assertSame(['SOP', 'SE', 'MEMO'], $recipient->fresh()->categories->pluck('code')->all());
        $this->actingAs($leader)->get(route('document-category.index'))->assertOk()
            ->assertSee('Kategori untuk SEKAR')->assertSeeInOrder(['SEKAR', '081380249801', 'SOP', 'SE', 'MEMO']);

        // Tanpa centang: kembali ke semua kategori.
        $this->actingAs($leader)->put(route('document-category.recipients.update', $recipient), [])->assertSessionHas('success');
        $this->assertCount(0, $recipient->fresh()->categories);
        $this->actingAs($leader)->get(route('document-category.index'))->assertSee('Semua kategori');

        $this->actingAs($leader)->put(route('document-category.recipients.update', $recipient), ['category_ids' => [999]])
            ->assertSessionHasErrors('category_ids.0');

        $staff = $this->member(Role::OD_STAFF);
        $this->actingAs($staff)->put(route('document-category.recipients.update', $recipient), ['category_ids' => [$ids['IK']]])->assertRedirect();
        $this->assertCount(0, $recipient->fresh()->categories);
    }

    public function test_without_managers_the_od_admin_number_is_used_when_set(): void
    {
        $this->post(route('document-request.store'), $this->payload('JD'));
        // Tanpa nomor pengelola dan tanpa nomor admin OD: hanya pemohon yang dikabari.
        $this->assertSame(['081234567890'], array_keys($this->sentMessages()));

        config(['od-report.admin_whatsapp' => '6289999999999']);
        $this->post(route('document-request.store'), $this->payload('JD', ['idempotency_key' => 'kunci-notif-2']));
        $this->assertStringContainsString('Pengajuan Dokumen Baru', $this->sentMessages()['089999999999']);
    }

    public function test_leader_manages_manager_numbers(): void
    {
        $leader = $this->member(Role::OD_LEADER);
        $staff = $this->member(Role::OD_STAFF);

        $this->actingAs($staff)->post(route('document-category.recipients.store'), ['recipient_name' => 'X', 'whatsapp' => '081234567890'])->assertRedirect();
        $this->assertSame(0, DocumentRequestRecipient::count());

        $this->actingAs($leader)->post(route('document-category.recipients.store'), ['recipient_name' => 'Admin OD', 'whatsapp' => '0812-3456-7890'])
            ->assertSessionHas('success');
        $recipient = DocumentRequestRecipient::sole();
        $this->assertSame('6281234567890', $recipient->whatsapp);

        $this->actingAs($leader)->get(route('document-category.index'))->assertOk()->assertSee('Admin OD')->assertSee('081234567890');

        $this->actingAs($leader)->post(route('document-category.recipients.store'), ['recipient_name' => 'Kembar', 'whatsapp' => '+62 812 3456 7890'])
            ->assertSessionHasErrors('whatsapp', null, 'recipient');
        $this->actingAs($leader)->post(route('document-category.recipients.store'), ['recipient_name' => 'Salah', 'whatsapp' => 'bukan nomor'])
            ->assertSessionHasErrors('whatsapp', null, 'recipient');

        $this->actingAs($leader)->delete(route('document-category.recipients.destroy', $recipient))->assertSessionHas('success');
        $this->assertModelMissing($recipient);
    }
}
