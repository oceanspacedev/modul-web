<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Jobs\SendTrainingInvitation;
use App\Models\Document;
use App\Models\Jabatan;
use App\Models\LoginOtp;
use App\Models\Role;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Models\Video;
use App\Services\MaterialQuizService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    private int $phoneSeq = 0;

    private function staff(array $attributes = []): User
    {
        return User::factory()->staff()->create($attributes);
    }

    private function trainer(array $attributes = []): User
    {
        return User::factory()->staff()->trainer()->create($attributes);
    }

    private function jabatanId(string $name): int
    {
        return Jabatan::named($name)->id;
    }

    private function makeDocument(): Document
    {
        return Document::create([
            'name' => 'SOP PENJUALAN',
            'divisi_id' => 1,
            'jabatan_id' => $this->jabatanId('STAFF'),
            'document_type' => 1,
            'path' => 'sop-penjualan-v1.pdf',
            'version' => 1,
        ]);
    }

    private function makeTraining(): Training
    {
        return Training::create([
            'title' => 'Training Keamanan',
            'trainer_id' => User::where('username', 'admin')->value('id'),
            'training_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'meeting_link' => 'https://zoom.us/j/1',
            'status' => TrainingStatus::Scheduled,
        ]);
    }

    private function addParticipant(Training $training): TrainingParticipant
    {
        return $training->participants()->create([
            'user_id' => User::factory()->staff()->create(['no_hp' => '0812345678'.str_pad((string) ++$this->phoneSeq, 2, '0', STR_PAD_LEFT)])->id,
            'token' => Str::random(40),
            'attendance_status' => 'pending',
        ]);
    }

    public function test_staff_with_view_permission_can_list_documents_but_not_deactivate_them(): void
    {
        $staff = $this->staff();
        $document = $this->makeDocument();

        $this->actingAs($staff)->get('/document')->assertOk()->assertDontSee('Nonaktifkan Dokumen');

        $this->actingAs($staff)->from('/document')->delete("/document/{$document->id}")
            ->assertRedirect('/document')
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted($document);
    }

    public function test_document_manager_can_deactivate_and_activate_documents(): void
    {
        $trainer = $this->trainer();
        $document = $this->makeDocument();

        $this->actingAs($trainer)->patch("/document/{$document->id}/deactivate")->assertRedirect('/document');
        $this->assertFalse($document->fresh()->is_active);
        $this->assertNotSoftDeleted($document);
        $this->assertNull(Document::find($document->id), 'Dokumen nonaktif harus tersembunyi di luar halaman kelola.');

        $this->actingAs($trainer)->get('/document')->assertOk()->assertSee('SOP PENJUALAN')->assertSee('Nonaktif')->assertSee('Aktifkan Dokumen');
        $this->actingAs($trainer)->get("/document/{$document->id}/edit")->assertOk();

        $this->actingAs($trainer)->patch("/document/{$document->id}/activate")->assertRedirect('/document');
        $this->assertTrue($document->fresh()->is_active);
    }

    public function test_document_manager_can_soft_delete_documents(): void
    {
        $trainer = $this->trainer();
        $document = $this->makeDocument();
        $quiz = app(MaterialQuizService::class)->sync($document, ['pretest' => '1', 'posttest' => '1']);

        $this->actingAs($trainer)->delete("/document/{$document->id}")->assertRedirect('/document');

        $this->assertSoftDeleted($document);
        $this->assertSoftDeleted($quiz);
        $this->assertNull(Document::withInactive()->find($document->id), 'Dokumen terhapus tidak boleh tampil di daftar dokumen.');
        $this->actingAs($trainer)->get("/document/{$document->id}/edit")->assertNotFound();
        $this->actingAs($trainer)->patch("/document/{$document->id}/activate")->assertNotFound();

        $this->actingAs($trainer)->get('/document?tab=terhapus')->assertOk()->assertSee('SOP PENJUALAN')->assertSee('Pulihkan');

        $this->actingAs($trainer)->patch("/document/{$document->id}/restore")->assertRedirect('/document?tab=terhapus');

        $this->assertNotSoftDeleted($document);
        $this->assertNotSoftDeleted($quiz);
        $this->assertTrue($document->fresh()->is_active);
        $this->actingAs($trainer)->get('/document?tab=terhapus')->assertOk()->assertSee('Tidak ada dokumen yang dihapus.');
    }

    public function test_staff_cannot_deactivate_or_delete_documents(): void
    {
        $staff = $this->staff();
        $document = $this->makeDocument();

        $this->actingAs($staff)->get('/document')->assertOk()->assertDontSee('Hapus Dokumen')->assertDontSee('Terhapus');
        $this->actingAs($staff)->from('/document')->patch("/document/{$document->id}/deactivate")->assertSessionHas('error');
        $this->assertTrue($document->fresh()->is_active);

        $document->delete();
        $this->actingAs($staff)->get('/document?tab=terhapus')->assertOk()->assertDontSee('SOP PENJUALAN');
        $this->actingAs($staff)->from('/document')->patch("/document/{$document->id}/restore")->assertSessionHas('error');
        $this->assertSoftDeleted($document);
    }

    public function test_destructive_actions_are_no_longer_reachable_with_get_requests(): void
    {
        $admin = User::where('username', 'admin')->first();
        $victim = User::factory()->staff()->create();
        $training = $this->makeTraining();
        $document = $this->makeDocument();

        $this->actingAs($admin)->get("/user/delete/{$victim->id}")->assertNotFound();
        $this->actingAs($admin)->get("/training/delete/{$training->id}")->assertNotFound();
        $this->actingAs($admin)->get("/document/delete/{$document->id}")->assertNotFound();

        $this->assertNotSoftDeleted($victim);
        $this->assertNotSoftDeleted($training);
        $this->assertNotSoftDeleted($document);
    }

    public function test_login_redirect_parameter_cannot_send_users_to_another_site(): void
    {
        $user = User::factory()->admin()->create(['username' => 'redirect_user']);

        $this->get('/?redirect='.urlencode('https://evil.test/phish'))->assertOk();

        $this->post('/login', ['username' => 'redirect_user', 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_redirect_parameter_still_returns_to_internal_pages(): void
    {
        User::factory()->admin()->create(['username' => 'internal_user']);

        $this->get('/?redirect='.urlencode(url('/video')))->assertOk();

        $this->post('/login', ['username' => 'internal_user', 'password' => 'password'])
            ->assertRedirect(url('/video'));
    }

    public function test_signed_in_user_opening_the_login_page_goes_to_the_dashboard(): void
    {
        $this->actingAs($this->staff())->get('/')->assertRedirect('/dashboard');
        $this->get('/login')->assertRedirect('/');
    }

    public function test_signed_in_user_without_dashboard_access_opening_the_login_page_goes_to_my_trainings(): void
    {
        Role::findByName(Role::USER, 'web')->revokePermissionTo(['View:Dashboard']);

        $this->actingAs($this->staff())->get('/')->assertRedirect('/my-trainings');
    }

    public function test_password_login_without_dashboard_access_goes_to_my_trainings(): void
    {
        Role::findByName(Role::USER, 'web')->revokePermissionTo(['View:Dashboard']);
        $this->staff(['username' => 'no_dashboard_user']);

        $this->post('/login', ['username' => 'no_dashboard_user', 'password' => 'password'])
            ->assertRedirect(route('training.my-trainings'));
    }

    public function test_otp_login_goes_to_the_users_home_page(): void
    {
        Role::findByName(Role::USER, 'web')->revokePermissionTo(['View:Dashboard']);
        $user = $this->staff(['username' => 'otp_home_user', 'no_hp' => '081200000002']);
        LoginOtp::create(['user_id' => $user->id, 'phone' => $user->no_hp, 'otp_code' => '123456', 'expires_at' => now()->addMinutes(5)]);

        $this->postJson('/login/otp/verify', ['username' => 'otp_home_user', 'otp' => '123456'])
            ->assertOk()
            ->assertJsonPath('redirect', route('training.my-trainings'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_otp_login_returns_to_the_page_opened_before_login(): void
    {
        $user = $this->staff(['username' => 'otp_intended_user', 'no_hp' => '081200000003']);
        LoginOtp::create(['user_id' => $user->id, 'phone' => $user->no_hp, 'otp_code' => '654321', 'expires_at' => now()->addMinutes(5)]);

        $this->get('/?redirect='.urlencode(url('/video')))->assertOk();

        $this->postJson('/login/otp/verify', ['username' => 'otp_intended_user', 'otp' => '654321'])
            ->assertOk()
            ->assertJsonPath('redirect', url('/video'));
    }

    public function test_password_login_is_throttled_after_repeated_failures(): void
    {
        User::factory()->create(['username' => 'throttled_user']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'throttled_user', 'password' => 'wrong'])
                ->assertSessionHas('error', 'Username / Nomor WhatsApp atau Password salah.');
        }

        $this->post('/login', ['username' => 'throttled_user', 'password' => 'password'])
            ->assertSessionHas('error', 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.');
        $this->assertGuest();
    }

    public function test_otp_verification_is_throttled_per_account(): void
    {
        User::factory()->create(['username' => 'otp_user', 'no_hp' => '081200000001']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login/otp/verify', ['username' => 'otp_user', 'otp' => '000000'])->assertUnprocessable();
        }

        $this->postJson('/login/otp/verify', ['username' => 'otp_user', 'otp' => '000000'])->assertTooManyRequests();
    }

    public function test_user_managers_cannot_grant_administrator_access(): void
    {
        $manager = $this->staff();
        $manager->givePermissionTo(['ViewAny:User', 'Create:User', 'Update:User', 'Delete:User', 'Restore:User']);

        $payload = [
            'username' => 'calon_admin',
            'nama_lengkap' => 'Calon Admin',
            'password' => 'rahasia123',
            'area_id' => 1,
            'divisi_id' => 1,
            'jabatan_id' => $this->jabatanId('STAFF'),
            'approval_id' => $manager->id,
        ];
        $adminRoles = ['roles' => Role::whereIn('name', Role::ADMIN_ROLES)->pluck('id')->all(), 'confirm_global_access' => '1'];

        // Tanpa hak menetapkan peran, kolom peran yang dikirim paksa diabaikan: akun tetap berperan dasar.
        $this->actingAs($manager)->post('/user', [...$payload, ...$adminRoles])->assertRedirect('/user');
        $created = User::where('username', 'calon_admin')->first();
        $this->assertSame([Role::USER], $created->roles->pluck('name')->all());
        $this->assertFalse($created->isAdmin());

        // Dengan hak menetapkan peran pun, peran admin tetap hanya milik Super Admin.
        $manager->givePermissionTo('Assign:Role');
        $this->actingAs($manager)->from('/user/create')->post('/user', [...$payload, ...$adminRoles, 'username' => 'calon_admin_dua'])
            ->assertRedirect('/user/create')
            ->assertSessionHasErrors(['roles']);
        $this->assertDatabaseMissing('users', ['username' => 'calon_admin_dua']);
    }

    public function test_user_validation_errors_are_returned_to_the_form(): void
    {
        $admin = User::where('username', 'admin')->first();

        $this->actingAs($admin)->from('/user/create')->post('/user', ['username' => 'admin'])
            ->assertRedirect('/user/create')
            ->assertSessionHasErrors(['username', 'nama_lengkap', 'password', 'area_id', 'divisi_id', 'jabatan_id']);
    }

    public function test_user_can_be_deactivated_and_restored(): void
    {
        $admin = User::where('username', 'admin')->first();
        $user = User::factory()->staff()->create();

        $this->actingAs($admin)->delete("/user/{$user->id}")->assertRedirect('/user');
        $this->assertSoftDeleted($user);

        $this->actingAs($admin)->patch("/user/{$user->id}/restore")->assertRedirect(route('user.index', ['tab' => 'arsip']));
        $this->assertNotSoftDeleted($user);
    }

    public function test_uploaded_document_extension_comes_from_its_contents_not_its_name(): void
    {
        Storage::fake('public');
        $admin = User::where('username', 'admin')->first();

        $this->actingAs($admin)->post('/document', [
            'file' => UploadedFile::fake()->create('laporan.html', 10, 'application/pdf'),
            'document_type' => 1,
            'divisi_id' => 1,
            'jabatan_id' => [$this->jabatanId('STAFF')],
        ])->assertRedirect('/document');

        $document = Document::where('name', 'LAPORAN')->firstOrFail();
        $this->assertStringEndsWith('.pdf', $document->path);
        Storage::disk('public')->assertExists('dokumen/'.$document->path);
        $this->assertSame(1, $document->versions()->count());
    }

    public function test_broadcast_queues_one_invitation_per_participant(): void
    {
        Queue::fake();
        $admin = User::where('username', 'admin')->first();
        $training = $this->makeTraining();
        $this->addParticipant($training);
        $this->addParticipant($training);

        $this->actingAs($admin)->post("/training/{$training->id}/broadcast-wa")->assertSessionHas('success');

        Queue::assertPushed(SendTrainingInvitation::class, 2);
        $this->assertSame(2, $training->participants()->where('wa_status', 'Dalam antrean')->count());
    }

    public function test_participant_routes_are_scoped_to_their_training(): void
    {
        $admin = User::where('username', 'admin')->first();
        $training = $this->makeTraining();
        $otherParticipant = $this->addParticipant($this->makeTraining());

        $this->actingAs($admin)
            ->post("/training/{$training->id}/reset-attendance/{$otherParticipant->id}")
            ->assertNotFound();
    }

    public function test_staff_cannot_manage_trainings(): void
    {
        $staff = $this->staff();
        $training = $this->makeTraining();

        $this->actingAs($staff)->from('/my-trainings')->delete("/training/{$training->id}")
            ->assertRedirect('/my-trainings')
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted($training);
    }

    public function test_comment_can_only_be_deleted_by_its_author_or_an_administrator(): void
    {
        $author = $this->staff();
        $stranger = $this->staff();
        $video = Video::create(['title' => 'Video Uji', 'video_type' => 'link', 'video_link' => 'https://youtu.be/abc']);
        $comment = $video->allComments()->create(['user_id' => $author->id, 'comment' => 'Pertanyaan penting']);

        $this->actingAs($stranger)->delete("/video/comments/{$comment->id}")->assertSessionHas('error');
        $this->assertModelExists($comment);

        $this->actingAs($author)->delete("/video/comments/{$comment->id}")->assertSessionHas('success');
        $this->assertModelMissing($comment);
    }
}
