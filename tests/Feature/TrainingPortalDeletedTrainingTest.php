<?php

namespace Tests\Feature;

use App\Enums\TrainingStatus;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An old WhatsApp link to a training that was deleted afterwards shows the portal's "link no longer active" page
 * instead of a server error.
 */
class TrainingPortalDeletedTrainingTest extends TestCase
{
    private function participantOfDeletedTraining(): TrainingParticipant
    {
        $training = Training::create([
            'title' => 'Training K3',
            'trainer_id' => User::where('username', 'admin')->value('id'),
            'training_date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => TrainingStatus::Ongoing,
            'has_attendance' => true,
            'has_pretest' => true,
            'has_posttest' => true,
        ]);

        $participant = $training->participants()->create([
            'user_id' => User::factory()->staff()->create()->id,
            'token' => Str::random(40),
            'attendance_status' => 'pending',
        ]);

        $training->delete();

        return $participant;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function portalRoutes(): array
    {
        return [
            'portal' => ['get', ''],
            'status' => ['get', '/status'],
            'attendance' => ['post', '/attendance'],
            'quiz' => ['get', '/quiz'],
            'quiz submit' => ['post', '/quiz'],
            'retake' => ['get', '/retake'],
            'retake post' => ['post', '/retake'],
            'result' => ['get', '/result'],
            'evaluation' => ['get', '/evaluation'],
            'evaluation submit' => ['post', '/evaluation'],
            'pretest' => ['get', '/pretest'],
            'pretest submit' => ['post', '/pretest'],
            'pretest retake' => ['get', '/pretest/retake'],
            'pretest result' => ['get', '/pretest/result'],
        ];
    }

    #[DataProvider('portalRoutes')]
    public function test_portal_route_of_a_deleted_training_is_not_found(string $method, string $path): void
    {
        $participant = $this->participantOfDeletedTraining();
        $this->assertSoftDeleted('trainings', ['id' => $participant->training_id]);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->{$method}("/training/portal/{$participant->token}{$path}", ['status' => 'hadir']);

        $response->assertNotFound();
    }

    public function test_portal_page_explains_the_link_is_no_longer_active(): void
    {
        $participant = $this->participantOfDeletedTraining();

        $this->get("/training/portal/{$participant->token}")
            ->assertNotFound()
            ->assertSee('Tautan tidak valid atau sudah tidak aktif');
    }
}
