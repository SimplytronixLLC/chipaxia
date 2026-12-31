<?php

use App\Mail\SupportTicketMail;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use App\Services\SupportNotificationService;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function supportNoticeUser(array $attributes = []): User
{
    return User::factory()->create(
        array_merge([
            'account_type' => 'buyer',
            'account_status' => 'approved',
            'is_admin' => false,
            'email_verified_at' => now(),
        ], $attributes)
    );
}

function supportNoticeAdmin(bool $emailEnabled = true): User
{
    $admin = supportNoticeUser([
        'is_admin' => true,
    ]);

    DB::table('admin_notification_preferences')->insert([
        'user_id' => $admin->id,
        'desktop' => false,
        'sound' => false,
        'email' => $emailEnabled,
        'digest' => false,
        'auto_refresh' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $admin;
}

function supportNoticeTicket(User $owner): SupportTicket
{
    return app(SupportTicketService::class)->create(
        $owner,
        [
            'subject' => 'Inventory upload assistance',
            'category' => 'inventory',
            'priority' => 'normal',
            'message' => 'CONFIDENTIAL CUSTOMER MESSAGE',
        ]
    );
}

function supportNoticeEvent(
    SupportTicket $ticket,
    string $type
): SupportTicketEvent {
    return $ticket->events()
        ->where('event', $type)
        ->latest('id')
        ->firstOrFail();
}

function dispatchSupportNotice(
    SupportTicketEvent $event
): void {
    (new SupportNotificationService)->dispatch($event->id);
}

beforeEach(function () {
    Mail::fake();

    // Isolate manual delivery tests from automatic
    // post-commit notification dispatch.
    $automaticDispatcher = Mockery::mock(
        SupportNotificationService::class
    );

    $automaticDispatcher->shouldReceive('dispatch')
        ->zeroOrMoreTimes()
        ->andReturnNull();

    $this->app->instance(
        SupportNotificationService::class,
        $automaticDispatcher
    );
});

it('sends ticket confirmation to the verified owner', function () {
    $owner = supportNoticeUser();
    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($owner->email)
            && $mail->reference === $ticket->reference
            && str_ends_with(
                $mail->ticketUrl,
                '/support/tickets/'.$ticket->id
            )
    );

    Mail::assertSentCount(1);
});

it('notifies administrators with email enabled', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin(true);
    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($admin->email)
            && str_ends_with(
                $mail->ticketUrl,
                '/admin/support/'.$ticket->id
            )
    );

    Mail::assertSentCount(2);
});

it('respects disabled administrator email preferences', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin(false);
    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertNotSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($admin->email)
    );

    Mail::assertSentCount(1);
});

it('prevents duplicate notification deliveries', function () {
    $owner = supportNoticeUser();
    $ticket = supportNoticeTicket($owner);
    $event = supportNoticeEvent($ticket, 'created');

    dispatchSupportNotice($event);
    dispatchSupportNotice($event);
    dispatchSupportNotice($event);

    Mail::assertSentCount(1);

    $this->assertDatabaseCount(
        'support_notification_deliveries',
        1
    );

    $this->assertDatabaseHas(
        'support_notification_deliveries',
        [
            'support_ticket_event_id' => $event->id,
            'user_id' => $owner->id,
            'status' => 'sent',
            'attempts' => 1,
        ]
    );
});

it('notifies the assigned administrator of customer replies', function () {
    $owner = supportNoticeUser();
    $assigned = supportNoticeAdmin();
    $other = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    $service = app(SupportTicketService::class);

    $service->assign(
        $ticket,
        $other,
        $assigned->id
    );

    $service->reply(
        $ticket,
        $owner,
        'Additional customer information'
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'reply_added')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($assigned->email)
    );

    Mail::assertNotSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($other->email)
    );

    Mail::assertSentCount(1);
});

it('notifies the owner of an administrator public reply', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    app(SupportTicketService::class)->reply(
        $ticket,
        $admin,
        'PUBLIC RESPONSE CONTENT'
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'reply_added')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($owner->email)
            && ! str_contains(
                $mail->render(),
                'PUBLIC RESPONSE CONTENT'
            )
    );

    Mail::assertSentCount(1);
});

it('never emails private administrator notes', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    app(SupportTicketService::class)->reply(
        $ticket,
        $admin,
        'PRIVATE ADMINISTRATOR NOTE',
        true
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'internal_note_added')
    );

    Mail::assertNothingSent();

    $this->assertDatabaseCount(
        'support_notification_deliveries',
        0
    );
});

it('notifies the newly assigned administrator', function () {
    $owner = supportNoticeUser();
    $actor = supportNoticeAdmin();
    $assigned = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    app(SupportTicketService::class)->assign(
        $ticket,
        $actor,
        $assigned->id
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'assignment_changed')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($assigned->email)
    );

    Mail::assertSentCount(1);
});

it('does not notify for unchanged assignments', function () {
    $owner = supportNoticeUser();
    $actor = supportNoticeAdmin();
    $assigned = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    $service = app(SupportTicketService::class);

    $service->assign(
        $ticket,
        $actor,
        $assigned->id
    );

    $service->assign(
        $ticket,
        $actor,
        $assigned->id
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'assignment_changed')
    );

    Mail::assertNothingSent();
});

it('notifies the owner when a ticket is resolved', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin();
    $ticket = supportNoticeTicket($owner);

    app(SupportTicketService::class)->changeStatus(
        $ticket,
        $admin,
        'resolved'
    );

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'status_changed')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($owner->email)
            && $mail->ticketStatus === 'Resolved'
    );

    Mail::assertSentCount(1);
});

it('does not send emails to unrelated users', function () {
    $owner = supportNoticeUser();
    $other = supportNoticeUser();
    $vendor = supportNoticeUser([
        'account_type' => 'distributor',
    ]);

    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertNotSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($other->email)
            || $mail->hasTo($vendor->email)
    );

    Mail::assertSentCount(1);
});

it('excludes administrators without verified email', function () {
    $owner = supportNoticeUser();
    $admin = supportNoticeAdmin();

    $admin->forceFill([
        'email_verified_at' => null,
    ])->save();

    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertNotSent(
        SupportTicketMail::class,
        fn ($mail) => $mail->hasTo($admin->email)
    );

    Mail::assertSentCount(1);
});

it('excludes confidential message content from email', function () {
    $owner = supportNoticeUser();
    $ticket = supportNoticeTicket($owner);

    dispatchSupportNotice(
        supportNoticeEvent($ticket, 'created')
    );

    Mail::assertSent(
        SupportTicketMail::class,
        function ($mail) {
            return ! str_contains(
                $mail->render(),
                'CONFIDENTIAL CUSTOMER MESSAGE'
            ) && $mail->attachments() === [];
        }
    );
});

it('ignores missing notification events safely', function () {
    (new SupportNotificationService)->dispatch(999999999);

    Mail::assertNothingSent();

    $this->assertDatabaseCount(
        'support_notification_deliveries',
        0
    );
});

it('records transport failure without deleting the ticket', function () {
    $owner = supportNoticeUser();
    $ticket = supportNoticeTicket($owner);
    $event = supportNoticeEvent($ticket, 'created');

    $pendingMail = Mockery::mock(
        PendingMail::class
    );

    $pendingMail->shouldReceive('send')
        ->once()
        ->andThrow(
            new RuntimeException(
                'Simulated SMTP failure'
            )
        );

    Mail::shouldReceive('to')
        ->once()
        ->with($owner->email)
        ->andReturn($pendingMail);

    dispatchSupportNotice($event);

    $this->assertDatabaseHas(
        'support_notification_deliveries',
        [
            'support_ticket_event_id' => $event->id,
            'user_id' => $owner->id,
            'status' => 'failed',
            'error_code' => 'mail_transport_failure',
            'attempts' => 1,
        ]
    );

    $this->assertDatabaseHas(
        'support_tickets',
        ['id' => $ticket->id]
    );

    expect($ticket->messages()->count())->toBe(1);
});
