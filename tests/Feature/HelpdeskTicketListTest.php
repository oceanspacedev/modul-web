<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentRequest;
use App\Models\OdDocumentStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Integrasi helpdesk (kontrak v1.3): daftar semua Permintaan Dokumen (GET tickets) dan snapshot untuk sumber mana pun.
 */
class HelpdeskTicketListTest extends TestCase
{
    private const TOKEN = 'token-uji-helpdesk';

    private User $pic;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 10:00:00');
        config(['services.helpdesk.api_token' => self::TOKEN, 'services.helpdesk.webhook_url' => null]);
        Http::fake(['whatsapp.test/*' => Http::response(['status' => true])]);
        $this->pic = User::factory()->staff()->create();
    }

    private function api(): self
    {
        return $this->withToken(self::TOKEN)->withHeader('Accept', 'application/json');
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: string}>  $processes  [judul, tahap, prioritas]
     */
    private function request(string $code, string $nama, array $processes, array $attributes = []): DocumentRequest
    {
        $category = DocumentCategory::where('code', explode('-', $code)[0])->firstOrFail();
        $request = DocumentRequest::create([
            'code' => $code, 'nama' => $nama, 'divisi' => 'HC', 'departemen' => 'Human Capital Management', 'jabatan' => 'Staff',
            'whatsapp' => '081234567890', 'email' => 'pemohon@example.com', 'tanggal' => today(), 'badan_usaha' => 'PT CVTOP',
            'document_category_id' => $category->id, 'source' => DocumentRequest::SOURCE_WEB, ...$attributes,
        ]);
        foreach ($processes as $i => [$title, $stage]) {
            $type = $stage === 'Selesai' ? OdDocumentStatus::TYPE_DONE : OdDocumentStatus::TYPE_OPEN;
            $request->processes()->create([
                'title' => $title, 'jenis' => $category->code, 'pic_user_id' => $this->pic->id, 'submitted_at' => today(),
                'month' => '2026-11', 'stage' => $stage, 'prioritas' => $processes[$i][2] ?? 'Medium', 'sort' => $i,
                'od_document_status_id' => OdDocumentStatus::firstOfType($type)->id,
            ]);
        }

        return $request;
    }

    private function seedTickets(): void
    {
        Carbon::setTestNow('2026-11-18 09:00:00');
        $this->request('SOP-20261118-UCEQ', 'ADMIN', [['ujian', 'Pengajuan diterima', 'Urgent']]);
        Carbon::setTestNow('2026-11-19 09:00:00');
        $this->request('IK-20261119-7AK8', 'Rizal Hamdi', [['Instruksi Kerja Proses Stock Opname', 'On Progress', 'High'], ['Retur', 'Pengajuan diterima', 'Low']]);
        Carbon::setTestNow('2026-11-24 09:00:00');
        $this->request('SE-20261124-AEMQ', 'Rizal Hamdi', [['Stock Opname', 'Selesai', 'High']], ['source' => DocumentRequest::SOURCE_HELPDESK]);
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->request('MEMO-20261125-ZZZZ', 'Dihapus Saja', [['Hapus', 'Pengajuan diterima']])->delete();
        Carbon::setTestNow('2026-11-27 09:00:00');
        $this->request('IK-20261127-BXAJ', 'RIZAL HAMDI', [['Ik Penerimaan Barang', 'Pengajuan diterima', 'Medium']], ['source' => DocumentRequest::SOURCE_HELPDESK]);
        Carbon::setTestNow('2026-11-27 10:00:00');
    }

    public function test_listing_requires_the_bearer_token(): void
    {
        $this->getJson('/api/helpdesk/v1/tickets')->assertUnauthorized();
        $this->withToken('salah')->getJson('/api/helpdesk/v1/tickets')->assertUnauthorized();
    }

    public function test_lists_every_source_newest_first_without_deleted_requests(): void
    {
        $this->seedTickets();

        $response = $this->api()->get('/api/helpdesk/v1/tickets')->assertOk()
            ->assertJsonPath('meta', [
                'current_page' => 1, 'per_page' => 25, 'total' => 4, 'last_page' => 1,
                'counts' => ['open' => 2, 'in_progress' => 1, 'done' => 1, 'cancelled' => 0],
            ]);

        $this->assertSame(['IK-20261127-BXAJ', 'SE-20261124-AEMQ', 'IK-20261119-7AK8', 'SOP-20261118-UCEQ'], array_column($response->json('data'), 'ref'));
        $this->assertSame(['helpdesk', 'helpdesk', 'web', 'web'], array_column($response->json('data'), 'source'));

        $first = $response->json('data.0');
        $this->assertSame([
            'ref' => 'IK-20261127-BXAJ',
            'url' => route('document-request.track', ['kode' => 'IK-20261127-BXAJ']),
            'track_url' => rtrim(config('app.url'), '/').route('document-request.track', ['kode' => 'IK-20261127-BXAJ'], false),
            'title' => 'Ik Penerimaan Barang',
            'category' => ['key' => 'IK', 'name' => DocumentCategory::where('code', 'IK')->value('name')],
            'reporter' => ['name' => 'RIZAL HAMDI', 'department' => 'Human Capital Management', 'business_entity' => 'PT CVTOP'],
            'priority' => 'Medium',
            'status' => ['code' => 'open', 'label' => 'Pengajuan diterima'],
            'progress' => 0,
            'source' => 'helpdesk',
            'created_at' => Carbon::parse('2026-11-27 09:00:00')->toIso8601String(),
            'updated_at' => Carbon::parse('2026-11-27 09:00:00')->toIso8601String(),
        ], $first);

        $this->api()->get('/api/helpdesk/v1/tickets')->assertJsonPath('data.2', fn (array $item) => $item['title'] === 'Instruksi Kerja Proses Stock Opname, Retur'
            && $item['priority'] === 'High' && $item['status'] === ['code' => 'in_progress', 'label' => 'On Progress'] && $item['progress'] === 25);
        $this->api()->get('/api/helpdesk/v1/tickets')->assertJsonPath('data.1.status', ['code' => 'done', 'label' => 'Selesai'])
            ->assertJsonPath('data.1.progress', 100);
    }

    public function test_pagination_meta(): void
    {
        $this->seedTickets();

        $this->api()->get('/api/helpdesk/v1/tickets?per_page=3&page=2')->assertOk()
            ->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.per_page', 3)
            ->assertJsonPath('meta.total', 4)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.ref', 'SOP-20261118-UCEQ')->assertJsonCount(1, 'data');

        $this->api()->get('/api/helpdesk/v1/tickets?page=9')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 4);
    }

    public function test_search_filters_by_code_requester_and_process_title_case_insensitively(): void
    {
        $this->seedTickets();
        $refs = fn (string $query) => array_column($this->api()->get('/api/helpdesk/v1/tickets?'.$query)->assertOk()->json('data'), 'ref');

        $this->assertSame(['IK-20261127-BXAJ', 'SE-20261124-AEMQ', 'IK-20261119-7AK8'], $refs('q=rizal'));
        $this->assertSame(['SE-20261124-AEMQ', 'IK-20261119-7AK8'], $refs('q=STOCK%20opname'));
        $this->assertSame(['SOP-20261118-UCEQ'], $refs('q=sop-2026'));
        $this->assertSame([], $refs('q=100%25'));

        // counts ikut q.
        $this->api()->get('/api/helpdesk/v1/tickets?q=rizal')
            ->assertJsonPath('meta.counts', ['open' => 1, 'in_progress' => 1, 'done' => 1, 'cancelled' => 0]);
    }

    public function test_status_filter_keeps_counts_over_all_statuses(): void
    {
        $this->seedTickets();

        $response = $this->api()->get('/api/helpdesk/v1/tickets?status=open')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.counts', ['open' => 2, 'in_progress' => 1, 'done' => 1, 'cancelled' => 0]);
        $this->assertSame(['IK-20261127-BXAJ', 'SOP-20261118-UCEQ'], array_column($response->json('data'), 'ref'));

        $this->api()->get('/api/helpdesk/v1/tickets?status=done')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ref', 'SE-20261124-AEMQ');
        $this->api()->get('/api/helpdesk/v1/tickets?status=cancelled')->assertJsonPath('meta.total', 0);
    }

    public function test_refs_filter_limits_the_list_and_the_counts(): void
    {
        $this->seedTickets();

        $response = $this->api()->get('/api/helpdesk/v1/tickets?'.http_build_query(['refs' => ['IK-20261119-7AK8', 'MEMO-20261125-ZZZZ', 'XX-20261101-AAAA']]))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.counts', ['open' => 0, 'in_progress' => 1, 'done' => 0, 'cancelled' => 0]);
        $this->assertSame(['IK-20261119-7AK8'], array_column($response->json('data'), 'ref'));

        $this->api()->get('/api/helpdesk/v1/tickets?'.http_build_query(['refs' => []]))->assertOk();
    }

    public function test_invalid_parameters_are_rejected(): void
    {
        $this->api()->get('/api/helpdesk/v1/tickets?'.http_build_query([
            'page' => 0, 'per_page' => 101, 'q' => str_repeat('a', 101), 'status' => 'selesai', 'refs' => array_fill(0, 201, 'IK-20261119-7AK8'),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'q', 'status', 'refs']);

        $this->api()->get('/api/helpdesk/v1/tickets?refs=IK-20261119-7AK8')->assertUnprocessable()->assertJsonValidationErrors(['refs']);
    }

    public function test_listing_runs_a_fixed_number_of_queries(): void
    {
        $this->seedTickets();
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->api()->get('/api/helpdesk/v1/tickets')->assertOk();

            return count(DB::getQueryLog());
        };

        $count(); // Pengaturan integrasi dibaca sekali lalu di-cache.
        $before = $count();
        $this->request('IK-20261127-MORE', 'Tambahan', [['A', 'On Progress'], ['B', 'Selesai']]);
        $this->assertSame($before, $count());
    }

    public function test_show_returns_web_requests_and_deleted_requests(): void
    {
        $this->seedTickets();

        $this->api()->get('/api/helpdesk/v1/tickets/IK-20261119-7AK8')->assertOk()
            ->assertJsonPath('data.ref', 'IK-20261119-7AK8')
            ->assertJsonPath('data.status', ['code' => 'in_progress', 'label' => 'On Progress'])
            ->assertJsonCount(2, 'data.items');

        $this->api()->get('/api/helpdesk/v1/tickets/MEMO-20261125-ZZZZ')->assertOk()
            ->assertJsonPath('data.status', ['code' => 'cancelled', 'label' => 'Dihapus']);

        $this->api()->get('/api/helpdesk/v1/tickets/IK-20261118-XXXX')->assertNotFound();
    }
}
