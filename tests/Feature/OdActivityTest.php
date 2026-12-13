<?php

namespace Tests\Feature;

use App\Models\OdActivity;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Daily, Weekly, Monthly OD Report dan bagian OD di Dashboard.
 */
class OdActivityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Rabu, 11 November 2026 (Week 2 November: 7–13 Nov).
        Carbon::setTestNow('2026-11-11 15:00:00');
    }

    private function member(string $access, string $name): User
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => $name]);
        $user->assignRole($access);

        return $user->fresh();
    }

    private function activity(User $user, string $date, string $name, array $attributes = []): OdActivity
    {
        return OdActivity::create([
            'user_id' => $user->id,
            'date' => $date,
            'name' => $name,
            'result' => OdActivity::RESULT_DONE,
            'saved_at' => now(),
            ...$attributes,
        ]);
    }

    public function test_activity_starts_as_draft_and_simpan_laporan_saves_it(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');

        $this->actingAs($staff)->post(route('od-report.daily.store'), [
            'date' => '2026-11-11', 'name' => 'Review IK gudang', 'result' => 'On Progress', 'kendala' => 'Menunggu PIC',
        ])->assertRedirect(route('od-report.daily.index'));
        $this->actingAs($staff)->post(route('od-report.daily.store'), ['date' => '2026-11-11', 'name' => 'Drafting SOP', 'result' => 'Done']);

        $draft = OdActivity::where('name', 'Review IK gudang')->sole();
        $this->assertTrue($draft->isDraft());
        $this->assertSame(1, $draft->sort);

        $this->actingAs($staff)->get(route('od-report.daily.index'))->assertOk()->assertSee('Draft hari ini (2)');

        $this->actingAs($staff)->post(route('od-report.daily.save'))->assertSessionHas('success');
        $this->assertSame(0, OdActivity::whereNull('saved_at')->count());

        $this->actingAs($staff)->post(route('od-report.daily.reopen'));
        $this->assertSame(2, OdActivity::whereNull('saved_at')->count());
    }

    public function test_past_day_activity_is_saved_right_away_and_old_drafts_are_saved_on_open(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $old = $this->activity($staff, '2026-11-09', 'Draft kemarin', ['saved_at' => null]);

        $this->actingAs($staff)->post(route('od-report.daily.store'), ['date' => '2026-11-10', 'name' => 'Lupa input', 'result' => 'Done']);
        $this->assertFalse(OdActivity::where('name', 'Lupa input')->sole()->isDraft());

        $this->actingAs($staff)->post(route('od-report.daily.store'), ['date' => '2026-11-12', 'name' => 'Besok', 'result' => 'Done'])
            ->assertSessionHasErrors('date');

        $this->actingAs($staff)->get(route('od-report.daily.index'))->assertOk();
        $this->assertFalse($old->fresh()->isDraft());
    }

    public function test_drafts_can_be_reordered_and_staff_cannot_touch_others_activities(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $other = $this->member(Role::OD_STAFF, 'STAFF LAIN');
        $first = $this->activity($staff, '2026-11-11', 'Satu', ['saved_at' => null, 'sort' => 1]);
        $second = $this->activity($staff, '2026-11-11', 'Dua', ['saved_at' => null, 'sort' => 2]);

        $this->actingAs($staff)->patch(route('od-report.daily.move', $second), ['direction' => 'up']);
        $this->assertSame([2, 1], [$first->fresh()->sort, $second->fresh()->sort]);

        $this->actingAs($other)->delete(route('od-report.daily.destroy', $first))->assertRedirect();
        $this->assertModelExists($first);
        $this->actingAs($other)->get(route('od-report.daily.edit', $first))->assertRedirect();
    }

    public function test_activity_cannot_link_a_document_the_user_cannot_see(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $other = $this->member(Role::OD_STAFF, 'STAFF LAIN');
        $document = OdDocument::create([
            'title' => 'SOP rahasia', 'jenis' => 'SOP', 'pic_user_id' => $other->id, 'submitted_at' => today(), 'month' => '2026-11',
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
        ]);

        $this->actingAs($staff)->post(route('od-report.daily.store'), [
            'date' => '2026-11-11', 'name' => 'Coba', 'result' => 'Done', 'od_document_id' => $document->id,
        ])->assertRedirect();
        $this->assertSame(0, OdActivity::count());
    }

    public function test_weekly_merges_the_same_job_in_a_week_and_staff_only_sees_their_own(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $other = $this->member(Role::OD_STAFF, 'STAFF LAIN');
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $this->activity($staff, '2026-11-09', 'Drafting IK Retur', ['result' => 'On Progress', 'kendala' => 'Data belum lengkap']);
        $this->activity($staff, '2026-11-10', 'Drafting IK Retur', ['result' => 'Done']);
        $this->activity($staff, '2026-11-03', 'Drafting IK Retur', ['result' => 'On Progress']);
        $this->activity($other, '2026-11-10', 'Pekerjaan orang lain');

        $response = $this->actingAs($staff)->get(route('od-report.weekly', ['bulan' => '2026-11']))->assertOk();
        $response->assertSee('Week 2')->assertSee('Week 1')->assertSee('2x')->assertSee('Data belum lengkap')
            ->assertDontSee('Pekerjaan orang lain');

        $this->actingAs($leader)->get(route('od-report.weekly', ['bulan' => '2026-11']))->assertSee('Pekerjaan orang lain');
        $this->actingAs($leader)->get(route('od-report.weekly', ['bulan' => '2026-11', 'status' => 'Done']))
            ->assertSee('Drafting IK Retur')->assertDontSee('On Progress</span>', false);
    }

    public function test_daily_text_is_the_afternoon_briefing_per_person(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'Sekar Ayuning');
        $staff = $this->member(Role::OD_STAFF, 'Rizal Hamdi');
        $this->member(Role::OD_STAFF, 'Tanpa Kerja');
        $this->activity($leader, '2026-11-11', 'Review SOP', ['saved_at' => null, 'result' => 'On Progress', 'kendala' => 'masuk review bu thia']);
        $this->activity($leader, '2026-11-11', 'Rekap absensi');
        $this->activity($staff, '2026-11-11', 'Drafting IK Retur');

        $this->actingAs($leader)->get(route('od-report.daily.index', ['teks' => 1]))->assertOk()
            ->assertSee("Terlampir\nAfternoon Briefing BusDev\n(Rabu, 11 November 2026)\n\n"
                ."SEKAR\n1. Review SOP\n   Hasil : On Progress\n   Kendala : masuk review bu thia\n   Solusi : -\n\n"
                ."2. Rekap absensi\n   Hasil : Done\n   Kendala : -\n   Solusi : -\n\n\n"
                ."RIZAL\n1. Drafting IK Retur\n   Hasil : Done\n   Kendala : -\n   Solusi : -</pre>", false)
            ->assertDontSee('TANPA');

        $this->actingAs($staff)->get(route('od-report.daily.index', ['teks' => 1]))
            ->assertSee("(Rabu, 11 November 2026)\n\nRIZAL\n1. Drafting IK Retur", false)->assertDontSee('Review SOP');
    }

    public function test_dashboard_and_monthly_render_with_data(): void
    {
        $leader = $this->member(Role::OD_LEADER, 'LEADER OD');
        $this->activity($leader, '2026-11-11', 'Review SOP');
        $this->activity($leader, '2026-11-02', 'Tahan dulu', ['result' => 'Hold']);
        OdDocument::create([
            'title' => 'SOP Penjualan', 'jenis' => 'SOP', 'pic_user_id' => $leader->id, 'submitted_at' => today(), 'month' => '2026-11',
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_DONE)->id,
        ]);

        $this->actingAs($leader)->get(route('dashboard'))->assertOk()
            ->assertSee('OD Report')->assertSee('1 pekerjaan berstatus Hold bulan ini')->assertSee('Penonton Video Materi');
        $this->actingAs($leader)->get(route('od-report.monthly', ['bulan' => '2026-11']))->assertOk()
            ->assertSee('SOP Penjualan')->assertSee('50%');
    }

    public function test_od_dashboard_is_part_of_the_main_dashboard(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        $this->activity($staff, '2026-11-10', 'Drafting IK');

        $this->actingAs($staff)->get('/od-report')->assertRedirect('/dashboard');
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee('OD Report')->assertSee('Drafting IK')->assertSee('Laporan hari ini belum diisi')
            ->assertDontSee('Dashboard OD');

        // Bukan anggota OD: tidak ada bagian OD.
        $this->actingAs(User::factory()->staff()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('Penonton Video Materi')->assertDontSee('Isi Daily');

        // ADMIN bisa membuka OD Report, tapi tidak diingatkan mengisi Daily karena bukan anggota tim.
        $this->actingAs(User::where('username', 'admin')->sole())->get(route('dashboard'))->assertOk()
            ->assertSee('Isi Daily')->assertDontSee('Laporan hari ini belum diisi');
    }

    public function test_od_member_without_dashboard_permission_still_gets_the_od_dashboard(): void
    {
        $staff = $this->member(Role::OD_STAFF, 'STAFF OD');
        // Tanpa peran dasar (pembawa View:Dashboard), hanya OD Staff.
        $staff->syncRoles([Role::OD_STAFF]);
        $staff = $staff->fresh();

        $this->assertFalse($staff->can('View:Dashboard'));
        $this->assertSame(route('dashboard'), $staff->homeUrl());
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee('Isi Daily')->assertDontSee('Penonton Video Materi');
    }
}
