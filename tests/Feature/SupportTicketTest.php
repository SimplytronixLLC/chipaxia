<?php

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportTicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function supportUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'email_verified_at' => now(),
        'is_admin' => false,
        'account_type' => 'buyer',
        'account_status' => 'approved',
    ], $attributes));
}

function sampleSupportTicket(User $user): SupportTicket
{
    return app(SupportTicketService::class)->create($user, [
        'subject' => 'Unable to submit RFQ',
        'category' => 'technical',
        'priority' => 'normal',
        'message' => 'The RFQ form is not working.',
    ]);
}

test('verified buyer can create a support ticket', function () {
    $user = supportUser();
    $ticket = sampleSupportTicket($user);

    expect($ticket->user_id)->toBe($user->id)
        ->and($ticket->status)->toBe('open')
        ->and($ticket->reference)->toStartWith('CX-SUP-')
        ->and($ticket->messages()->count())->toBe(1)
        ->and($ticket->events()->count())->toBe(1);
});

test('verified pending vendor can contact support', function () {
    $vendor = supportUser([
        'account_type' => 'distributor',
        'account_status' => 'pending',
    ]);

    $ticket = sampleSupportTicket($vendor);

    expect($ticket->user_id)->toBe($vendor->id);
});

test('unverified user cannot create a ticket', function () {
    $user = supportUser(['email_verified_at' => null]);

    expect(fn () => sampleSupportTicket($user))
        ->toThrow(AuthorizationException::class);
});

test('users cannot access another users ticket', function () {
    $owner = supportUser();
    $other = supportUser();
    $ticket = sampleSupportTicket($owner);

    expect(Gate::forUser($other)->allows('view', $ticket))
        ->toBeFalse();

    expect(fn () => app(SupportTicketService::class)
        ->reply($ticket, $other, 'Unauthorized reply'))
        ->toThrow(AuthorizationException::class);
});

test('administrator can reply and assign tickets', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);
    $service = app(SupportTicketService::class);

    $service->assign($ticket, $admin, $admin->id);
    $service->reply($ticket, $admin, 'We are investigating.');

    expect((int) $ticket->refresh()->assigned_to)
        ->toBe($admin->id)
        ->and($ticket->publicMessages()->count())->toBe(2);
});

test('internal notes are excluded from public messages', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);

    app(SupportTicketService::class)->reply(
        $ticket,
        $admin,
        'Private investigation details',
        true
    );

    expect($ticket->messages()->count())->toBe(2)
        ->and($ticket->publicMessages()->count())->toBe(1);
});

test('buyer cannot create an internal note', function () {
    $owner = supportUser();
    $ticket = sampleSupportTicket($owner);

    expect(fn () => app(SupportTicketService::class)
        ->reply($ticket, $owner, 'Private note', true))
        ->toThrow(AuthorizationException::class);
});

test('buyer cannot resolve a ticket', function () {
    $owner = supportUser();
    $ticket = sampleSupportTicket($owner);

    expect(fn () => app(SupportTicketService::class)
        ->changeStatus($ticket, $owner, 'resolved'))
        ->toThrow(AuthorizationException::class);
});

test('ticket can be resolved closed and reopened', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);
    $service = app(SupportTicketService::class);

    $ticket = $service->changeStatus(
        $ticket, $admin, 'in_progress'
    );

    $ticket = $service->changeStatus(
        $ticket, $admin, 'resolved'
    );

    expect($ticket->resolved_at)->not->toBeNull();

    $ticket = $service->changeStatus(
        $ticket, $owner, 'closed'
    );

    expect($ticket->status)->toBe('closed');

    $ticket = $service->changeStatus(
        $ticket, $owner, 'reopened'
    );

    expect($ticket->status)->toBe('reopened')
        ->and($ticket->resolved_at)->toBeNull()
        ->and($ticket->closed_at)->toBeNull();
});

test('invalid status transitions are rejected', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);

    expect(fn () => app(SupportTicketService::class)
        ->changeStatus($ticket, $admin, 'closed'))
        ->toThrow(ValidationException::class);
});

test('user reply returns awaiting ticket to in progress', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);
    $service = app(SupportTicketService::class);

    $service->changeStatus($ticket, $admin, 'awaiting_user');
    $service->reply($ticket, $owner, 'Additional information');

    expect($ticket->refresh()->status)->toBe('in_progress');
});

test('ticket references are unique', function () {
    $user = supportUser();

    $first = sampleSupportTicket($user);
    $second = sampleSupportTicket($user);

    expect($first->reference)->not->toBe($second->reference);
});

test('non administrators cannot be assigned tickets', function () {
    $owner = supportUser();
    $admin = supportUser(['is_admin' => true]);
    $ticket = sampleSupportTicket($owner);

    expect(fn () => app(SupportTicketService::class)
        ->assign($ticket, $admin, $owner->id))
        ->toThrow(ValidationException::class);
});
