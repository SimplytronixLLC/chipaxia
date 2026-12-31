<?php

namespace Tests\Feature;

use App\Mail\SupportTicketMail;
use App\Models\User;
use App\Services\SupportNotificationProcessor;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SupportBackgroundNotificationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config(['support.background_notifications' => true]);
        Mail::fake();
    }

    private function user(bool $admin = false): User
    {
        return User::factory()->create(['account_type' => 'buyer', 'account_status' => 'approved', 'is_admin' => $admin, 'email_verified_at' => now()]);
    }

    private function ticket(User $user)
    {
        return app(SupportTicketService::class)->create($user, ['subject' => 'Private subject', 'category' => 'technical', 'priority' => 'normal', 'message' => 'Private message']);
    }

    public function test_snapshot_is_delivered_once_outside_transaction(): void
    {
        $owner = $this->user();
        $ticket = $this->ticket($owner);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('support_notification_outbox', 1);
        $this->assertDatabaseHas('support_notification_deliveries', ['user_id' => $owner->id, 'status' => 'pending']);
        app(SupportNotificationProcessor::class)->run();
        app(SupportNotificationProcessor::class)->run();
        Mail::assertSent(SupportTicketMail::class, fn ($mail) => $mail->hasTo($owner->email) && $mail->ticketSubject === 'Support request' && $mail->reference === $ticket->reference);
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('support_notification_outbox', ['status' => 'completed']);
    }

    public function test_rollback_removes_snapshots(): void
    {
        $owner = $this->user();
        DB::beginTransaction();
        try {
            $this->ticket($owner);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('support_notification_outbox', 0);
        $this->assertDatabaseCount('support_notification_deliveries', 0);
        Mail::assertNothingSent();
    }

    public function test_revoked_verification_cancels_delivery(): void
    {
        $owner = $this->user();
        $this->ticket($owner);
        $owner->forceFill(['email_verified_at' => null])->save();
        app(SupportNotificationProcessor::class)->run();
        Mail::assertNothingSent();
        $this->assertDatabaseHas('support_notification_deliveries', ['status' => 'cancelled']);
    }

    public function test_status_snapshot_and_private_note_exclusion(): void
    {
        $owner = $this->user();
        $admin = $this->user(true);
        $ticket = $this->ticket($owner);
        $service = app(SupportTicketService::class);
        $service->reply($ticket, $admin, 'Private note', true);
        $service->changeStatus($ticket, $admin, 'resolved');
        $service->changeStatus($ticket, $admin, 'reopened');
        app(SupportNotificationProcessor::class)->run();
        Mail::assertSentCount(3);
        Mail::assertSent(SupportTicketMail::class, fn ($mail) => $mail->heading === 'Support ticket resolved' && $mail->ticketStatus === 'Resolved');
    }

    public function test_admin_preference_is_revalidated(): void
    {
        $owner = $this->user();
        $admin = $this->user(true);
        DB::table('admin_notification_preferences')->insert(['user_id' => $admin->id, 'support_email' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->ticket($owner);
        DB::table('admin_notification_preferences')->where('user_id', $admin->id)->update(['support_email' => false]);
        app(SupportNotificationProcessor::class)->run();
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('support_notification_deliveries', ['user_id' => $admin->id, 'status' => 'cancelled']);
    }

    public function test_transport_exception_is_uncertain_and_not_retried(): void
    {
        $owner = $this->user();
        $this->ticket($owner);
        $pending = \Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->once()->andThrow(new \RuntimeException('Simulated failure'));
        Mail::shouldReceive('to')->once()->with($owner->email)->andReturn($pending);
        app(SupportNotificationProcessor::class)->run();
        app(SupportNotificationProcessor::class)->run();
        $this->assertDatabaseHas('support_notification_deliveries', ['status' => 'uncertain', 'attempts' => 1]);
        $this->assertDatabaseHas('support_notification_outbox', ['status' => 'failed']);
    }
}
