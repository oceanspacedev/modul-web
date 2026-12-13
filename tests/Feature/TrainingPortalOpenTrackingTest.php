<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\TrainingPortalOpen;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The trainer can see whether and when each participant opened their portal link, so a participant's claim that
 * they opened it can be checked against a record.
 */
class TrainingPortalOpenTrackingTest extends TestCase
{
    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private User $admin;

    private Training $training;

    private TrainingParticipant $participant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->training = Training::create([
            'title' => 'Training K3',
            'trainer_id' => $this->admin->id,
            'training_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => TrainingStatus::Ongoing,
            'has_attendance' => true,
            'has_pretest' => false,
            'has_posttest' => false,
        ]);
        $this->participant = TrainingParticipant::createFor($this->training, User::factory()->staff()->create()->id);
    }

    private function open(string $agent = self::PHONE, string $path = '', array $headers = [])
    {
        return $this->withHeaders(['User-Agent' => $agent, ...$headers])->get('/training/portal/'.$this->participant->token.$path);
    }

    public function test_opening_the_link_records_when_and_from_which_device(): void
    {
        Carbon::setTestNow('2026-12-11 09:15:00');

        $this->open()->assertOk();

        $participant = $this->participant->fresh();
        $this->assertSame('2026-12-11 09:15:00', $participant->portal_first_opened_at->toDateTimeString());
        $this->assertSame('2026-12-11 09:15:00', $participant->portal_last_opened_at->toDateTimeString());
        $this->assertSame(1, $participant->portal_open_count);

        $open = $participant->portalOpens()->sole();
        $this->assertSame(TrainingPortalOpen::PAGE_PORTAL, $open->page);
        $this->assertSame('127.0.0.1', $open->ip_address);
        $this->assertSame('Android · Chrome', $open->deviceLabel());
    }

    public function test_later_opens_keep_the_first_time_and_reloads_count_once(): void
    {
        Carbon::setTestNow('2026-12-11 09:15:00');
        $this->open();

        // A reload within a minute from the same device is the same visit.
        Carbon::setTestNow('2026-12-11 09:15:30');
        $this->open();
        $this->assertSame(1, $this->participant->fresh()->portal_open_count);

        Carbon::setTestNow('2026-12-11 13:40:00');
        $this->open();

        $participant = $this->participant->fresh();
        $this->assertSame('2026-12-11 09:15:00', $participant->portal_first_opened_at->toDateTimeString());
        $this->assertSame('2026-12-11 13:40:00', $participant->portal_last_opened_at->toDateTimeString());
        $this->assertSame(2, $participant->portal_open_count);
        $this->assertSame(2, $participant->portalOpens()->count());
    }

    public function test_link_previews_and_prefetches_do_not_count_as_opened(): void
    {
        $this->open('WhatsApp/2.23.20.0 A')->assertOk();
        $this->open('facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)')->assertOk();
        $this->open(self::PHONE, '', ['Sec-Purpose' => 'prefetch;prerender'])->assertOk();

        $this->assertNull($this->participant->fresh()->portal_first_opened_at);
        $this->assertSame(0, TrainingPortalOpen::count());
    }

    public function test_a_trainer_checking_the_participants_link_does_not_count_as_opened(): void
    {
        $this->actingAs($this->admin)->open()->assertOk();

        $this->assertNull($this->participant->fresh()->portal_first_opened_at);
    }

    public function test_the_participant_opening_their_own_link_while_signed_in_counts(): void
    {
        $this->actingAs($this->participant->user)->open()->assertOk();

        $this->assertSame(1, $this->participant->fresh()->portal_open_count);
    }

    public function test_the_status_poll_and_redirected_pages_are_not_recorded(): void
    {
        $this->open(self::PHONE, '/status')->assertOk();
        // No quiz in this training: the quiz address only redirects back to the portal.
        $this->open(self::PHONE, '/quiz')->assertRedirect();

        $this->assertSame(0, TrainingPortalOpen::count());
    }

    public function test_the_roster_shows_who_opened_the_link_and_can_filter_on_it(): void
    {
        Carbon::setTestNow('2026-12-11 09:15:00');
        $this->open();
        $unopened = TrainingParticipant::createFor($this->training, User::factory()->staff()->create()->id);
        $this->flushHeaders();

        $ids = fn (array $query) => $this->actingAs($this->admin)
            ->get(route('training.show', [$this->training, ...$query]))
            ->assertOk()
            ->viewData('participants')->pluck('id')->all();

        $this->assertSame([$this->participant->id], $ids(['link' => 'sudah']));
        $this->assertSame([$unopened->id], $ids(['link' => 'belum']));
        $this->assertSame([$this->participant->id, $unopened->id], $ids(['sort' => 'link_pertama', 'arah' => 'desc']));

        $this->actingAs($this->admin)->get(route('training.show', $this->training))
            ->assertSee('Sudah dibuka')
            ->assertSee('Belum dibuka')
            ->assertSee('Riwayat Buka Link Portal')
            ->assertSee('11 Des 2026, 09:15:00')
            ->assertSee('Android · Chrome');
    }

    public function test_removing_a_participant_removes_their_open_history(): void
    {
        $this->open();

        $this->participant->fresh()->remove();

        $this->assertSame(0, TrainingPortalOpen::count());
    }
}
