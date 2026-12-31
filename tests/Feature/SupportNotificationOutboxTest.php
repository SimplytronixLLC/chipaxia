<?php

use App\Models\User;
use App\Services\SupportNotificationOutboxService;
use App\Services\SupportTicketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

function supportOutboxEvent(): int
{
    $owner = User::factory()->create([
        'account_type' => 'buyer',
        'account_status' => 'approved',
        'is_admin' => false,
        'email_verified_at' => now(),
    ]);

    $ticket = app(SupportTicketService::class)->create(
        $owner,
        [
            'subject' => 'Outbox verification',
            'category' => 'technical',
            'priority' => 'normal',
            'message' => 'Support outbox test',
        ]
    );

    return (int) $ticket->events()
        ->where('event', 'created')
        ->firstOrFail()
        ->id;
}

function supportOutboxService(): SupportNotificationOutboxService
{
    return app(SupportNotificationOutboxService::class);
}

function supportOutboxId(int $eventId): int
{
    return (int) DB::table('support_notification_outbox')
        ->where('support_ticket_event_id', $eventId)
        ->value('id');
}

it('persists pending notification events', function () {
    $eventId = supportOutboxEvent();

    supportOutboxService()->enqueue($eventId);

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'support_ticket_event_id' => $eventId,
            'status' => 'pending',
            'attempts' => 0,
        ]
    );
});

it('prevents duplicate outbox entries', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();

    $service->enqueue($eventId);
    $service->enqueue($eventId);
    $service->enqueue($eventId);

    $this->assertDatabaseCount(
        'support_notification_outbox',
        1
    );
});

it('returns eligible pending events', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    expect($service->pendingIds())
        ->toBe([supportOutboxId($eventId)]);
});

it('excludes events scheduled for future processing', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    DB::table('support_notification_outbox')
        ->where('support_ticket_event_id', $eventId)
        ->update([
            'available_at' => now()->addHour(),
        ]);

    expect($service->pendingIds())->toBe([]);

    expect(
        $service->claim(supportOutboxId($eventId))
    )->toBeFalse();
});

it('allows an event to be claimed only once', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    expect($service->claim($id))->toBeTrue();

    expect($service->claim($id))->toBeFalse();

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'id' => $id,
            'status' => 'processing',
            'attempts' => 1,
        ]
    );
});

it('completes a claimed event', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    $service->claim($id);

    expect($service->complete($id))->toBeTrue();

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'id' => $id,
            'status' => 'completed',
            'attempts' => 1,
            'error_code' => null,
        ]
    );

    expect($service->pendingIds())->toBe([]);
});

it('records processing failures', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    $service->claim($id);

    expect(
        $service->fail($id, 'simulated_failure')
    )->toBeTrue();

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'id' => $id,
            'status' => 'failed',
            'error_code' => 'simulated_failure',
        ]
    );
});

it('marks interrupted processing as uncertain', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    $service->claim($id);

    DB::table('support_notification_outbox')
        ->where('id', $id)
        ->update([
            'claimed_at' => now()->subHours(2),
        ]);

    expect($service->markInterrupted())->toBe(1);

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'id' => $id,
            'status' => 'uncertain',
            'error_code' => 'processing_interrupted',
        ]
    );

    expect($service->pendingIds())->toBe([]);

    expect($service->claim($id))->toBeFalse();
});

it('does not interrupt recently claimed events', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    $service->claim($id);

    expect($service->markInterrupted())->toBe(0);

    $this->assertDatabaseHas(
        'support_notification_outbox',
        [
            'id' => $id,
            'status' => 'processing',
        ]
    );
});

it('rejects invalid state transitions', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    $id = supportOutboxId($eventId);

    expect($service->complete($id))->toBeFalse();

    expect($service->fail($id))->toBeFalse();

    $service->claim($id);
    $service->complete($id);

    expect($service->claim($id))->toBeFalse();

    expect($service->fail($id))->toBeFalse();
});

it('rolls back outbox entries with their transaction', function () {
    $eventId = supportOutboxEvent();

    DB::beginTransaction();

    try {
        supportOutboxService()->enqueue($eventId);

        $this->assertDatabaseCount(
            'support_notification_outbox',
            1
        );
    } finally {
        DB::rollBack();
    }

    $this->assertDatabaseCount(
        'support_notification_outbox',
        0
    );
});

it('reports notification processing totals', function () {
    $eventId = supportOutboxEvent();

    $service = supportOutboxService();
    $service->enqueue($eventId);

    expect($service->summary())->toBe([
        'pending' => 1,
        'processing' => 0,
        'completed' => 0,
        'failed' => 0,
        'uncertain' => 0,
    ]);

    $id = supportOutboxId($eventId);

    $service->claim($id);
    $service->complete($id);

    expect($service->summary())->toBe([
        'pending' => 0,
        'processing' => 0,
        'completed' => 1,
        'failed' => 0,
        'uncertain' => 0,
    ]);
});
