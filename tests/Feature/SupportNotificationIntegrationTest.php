<?php

namespace Tests\Feature;

use App\Mail\SupportTicketMail;
use App\Models\User;
use App\Services\SupportNotificationService;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportNotificationIntegrationTest extends TestCase
{
    use DatabaseMigrations;

    private function integratedSupportUser(
        array $attributes = []
    ): User {
        return User::factory()->create(
            array_merge([
                'account_type' => 'buyer',
                'account_status' => 'approved',
                'is_admin' => false,
                'email_verified_at' => now(),
            ], $attributes)
        );
    }

    private function integratedSupportPayload(): array
    {
        return [
            'subject' => 'Support integration test',
            'category' => 'technical',
            'priority' => 'normal',
            'message' => 'Customer support request',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('support_private');
    }

    public function test_automatically_sends_confirmation_after_ticket_commit(): void
    {
        $owner = $this->integratedSupportUser();

        $ticket = app(SupportTicketService::class)
            ->create(
                $owner,
                $this->integratedSupportPayload()
            );

        Mail::assertSent(
            SupportTicketMail::class,
            fn ($mail) => $mail->hasTo($owner->email)
                && $mail->reference === $ticket->reference
        );

        Mail::assertSentCount(1);

        $this->assertDatabaseHas(
            'support_notification_deliveries',
            [
                'user_id' => $owner->id,
                'status' => 'sent',
            ]
        );
    }

    public function test_waits_until_the_outer_transaction_commits(): void
    {
        $owner = $this->integratedSupportUser();

        DB::beginTransaction();

        try {
            app(SupportTicketService::class)->create(
                $owner,
                $this->integratedSupportPayload()
            );

            Mail::assertNothingSent();

            $this->assertDatabaseCount(
                'support_notification_deliveries',
                0
            );

            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        Mail::assertSentCount(1);
    }

    public function test_does_not_send_notifications_for_rolled_back_tickets(): void
    {
        $owner = $this->integratedSupportUser();

        DB::beginTransaction();

        try {
            app(SupportTicketService::class)->create(
                $owner,
                $this->integratedSupportPayload()
            );

            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }

        Mail::assertNothingSent();

        $this->assertDatabaseCount(
            'support_tickets',
            0
        );

        $this->assertDatabaseCount(
            'support_notification_deliveries',
            0
        );
    }

    public function test_automatically_notifies_customers_of_public_replies(): void
    {
        $owner = $this->integratedSupportUser();

        $admin = $this->integratedSupportUser([
            'is_admin' => true,
        ]);

        $service = app(SupportTicketService::class);

        $ticket = $service->create(
            $owner,
            $this->integratedSupportPayload()
        );

        Mail::fake();

        $service->reply(
            $ticket,
            $admin,
            'Public administrator response'
        );

        Mail::assertSent(
            SupportTicketMail::class,
            fn ($mail) => $mail->hasTo($owner->email)
                && $mail->heading === 'Support team response'
        );

        Mail::assertSentCount(1);
    }

    public function test_does_not_automatically_email_private_notes(): void
    {
        $owner = $this->integratedSupportUser();

        $admin = $this->integratedSupportUser([
            'is_admin' => true,
        ]);

        $service = app(SupportTicketService::class);

        $ticket = $service->create(
            $owner,
            $this->integratedSupportPayload()
        );

        Mail::fake();

        $service->reply(
            $ticket,
            $admin,
            'Private administrator information',
            true
        );

        Mail::assertNothingSent();
    }

    public function test_preserves_committed_attachments_when_notification_dispatch_fails(): void
    {
        $owner = $this->integratedSupportUser();

        $notification = \Mockery::mock(
            SupportNotificationService::class
        );

        $notification->shouldReceive('dispatch')
            ->once()
            ->andThrow(
                new \RuntimeException(
                    'Simulated post-commit notification failure'
                )
            );

        $this->app->instance(
            SupportNotificationService::class,
            $notification
        );

        $ticket = app(SupportTicketService::class)
            ->create(
                $owner,
                $this->integratedSupportPayload(),
                [
                    UploadedFile::fake()->createWithContent(
                        'report.txt',
                        'Support diagnostic information'
                    ),
                ]
            );

        $this->assertDatabaseHas(
            'support_tickets',
            ['id' => $ticket->id]
        );

        $attachment = $ticket->messages()
            ->firstOrFail()
            ->attachments()
            ->firstOrFail();

        Storage::disk('support_private')
            ->assertExists($attachment->path);

        $this->assertDatabaseHas(
            'support_attachments',
            ['id' => $attachment->id]
        );
    }

    public function test_does_not_resend_automatically_delivered_notifications(): void
    {
        $owner = $this->integratedSupportUser();

        $ticket = app(SupportTicketService::class)
            ->create(
                $owner,
                $this->integratedSupportPayload()
            );

        $event = $ticket->events()
            ->where('event', 'created')
            ->firstOrFail();

        app(SupportNotificationService::class)
            ->dispatch($event->id);

        Mail::assertSentCount(1);

        $this->assertDatabaseCount(
            'support_notification_deliveries',
            1
        );
    }
}
