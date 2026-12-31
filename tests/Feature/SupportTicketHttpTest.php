<?php

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function supportHttpUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'email_verified_at' => now(),
        'account_type' => 'buyer',
        'account_status' => 'approved',
        'is_admin' => false,
    ], $attributes));
}

function supportHttpPayload(): array
{
    return [
        'subject' => 'Unable to submit RFQ',
        'category' => 'technical',
        'priority' => 'normal',
        'message' => 'Please help me submit my RFQ.',
    ];
}

function supportHttpTicket(User $user): SupportTicket
{
    return app(SupportTicketService::class)
        ->create($user, supportHttpPayload());
}

test('guest cannot access support tickets', function () {
    $this->get('/support/tickets')
        ->assertRedirect('/login');
});

test('unverified user cannot access support tickets', function () {
    $user = supportHttpUser([
        'email_verified_at' => null,
    ]);

    $this->actingAs($user)
        ->get('/support/tickets')
        ->assertRedirect(route('verification.notice'));
});

test('verified buyer can open support dashboard', function () {
    $this->actingAs(supportHttpUser())
        ->get('/support/tickets')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Support/Tickets/Index')
            ->has('tickets.data', 0)
        );
});

test('pending distributor can access support', function () {
    $user = supportHttpUser([
        'account_type' => 'distributor',
        'account_status' => 'pending',
    ]);

    $this->actingAs($user)
        ->get('/support/tickets')
        ->assertOk();
});

test('verified user can open ticket creation form', function () {
    $this->actingAs(supportHttpUser())
        ->get('/support/tickets/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Support/Tickets/Create')
            ->has('categories')
            ->has('priorities')
        );
});

test('user can submit a support ticket', function () {
    $user = supportHttpUser();

    $response = $this->actingAs($user)
        ->post('/support/tickets', supportHttpPayload());

    $ticket = SupportTicket::where('user_id', $user->id)
        ->firstOrFail();

    $response->assertRedirect(
        route('support.tickets.show', $ticket)
    );

    expect($ticket->status)->toBe('open');

    $this->assertDatabaseHas('support_messages', [
        'support_ticket_id' => $ticket->id,
        'user_id' => $user->id,
        'is_internal' => false,
    ]);
});

test('invalid ticket submission is rejected', function () {
    $this->actingAs(supportHttpUser())
        ->post('/support/tickets', [])
        ->assertSessionHasErrors([
            'subject',
            'category',
            'priority',
            'message',
        ]);
});

test('user dashboard lists only owned tickets', function () {
    $owner = supportHttpUser();
    $other = supportHttpUser();

    $ticket = supportHttpTicket($owner);
    supportHttpTicket($other);

    $this->actingAs($owner)
        ->get('/support/tickets')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Support/Tickets/Index')
            ->has('tickets.data', 1)
            ->where('tickets.data.0.id', $ticket->id)
        );
});

test('ticket owner can view conversation', function () {
    $owner = supportHttpUser();
    $ticket = supportHttpTicket($owner);

    $this->actingAs($owner)
        ->get("/support/tickets/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Support/Tickets/Show')
            ->where('ticket.id', $ticket->id)
            ->has('messages.data', 1)
            ->where('permissions.reply', true)
        );
});

test('other user cannot view or modify ticket', function () {
    $ticket = supportHttpTicket(supportHttpUser());

    $this->actingAs(supportHttpUser());

    $this->get("/support/tickets/{$ticket->id}")
        ->assertForbidden();

    $this->post("/support/tickets/{$ticket->id}/reply", [
        'message' => 'Unauthorized reply',
    ])->assertForbidden();

    $this->post("/support/tickets/{$ticket->id}/close")
        ->assertForbidden();

    $this->post("/support/tickets/{$ticket->id}/reopen")
        ->assertForbidden();
});

test('user can reply but cannot create internal notes', function () {
    $owner = supportHttpUser();
    $ticket = supportHttpTicket($owner);

    $this->actingAs($owner)
        ->post("/support/tickets/{$ticket->id}/reply", [
            'message' => 'Additional information',
            'is_internal' => true,
        ])->assertRedirect();

    $this->assertDatabaseHas('support_messages', [
        'support_ticket_id' => $ticket->id,
        'message' => 'Additional information',
        'is_internal' => false,
    ]);
});

test('internal admin notes are hidden from ticket owner', function () {
    $owner = supportHttpUser();
    $admin = supportHttpUser(['is_admin' => true]);
    $ticket = supportHttpTicket($owner);

    app(SupportTicketService::class)->reply(
        $ticket,
        $admin,
        'Private administrative note',
        true
    );

    $this->actingAs($owner)
        ->get("/support/tickets/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 1)
            ->where(
                'messages.data.0.message',
                supportHttpPayload()['message']
            )
        );
});

test('owner can close and reopen resolved ticket', function () {
    $owner = supportHttpUser();
    $admin = supportHttpUser(['is_admin' => true]);
    $ticket = supportHttpTicket($owner);

    app(SupportTicketService::class)->changeStatus(
        $ticket,
        $admin,
        'resolved'
    );

    $this->actingAs($owner)
        ->post("/support/tickets/{$ticket->id}/close")
        ->assertRedirect();

    expect($ticket->fresh()->status)->toBe('closed');

    $this->post("/support/tickets/{$ticket->id}/reopen")
        ->assertRedirect();

    expect($ticket->fresh()->status)->toBe('reopened');
});

test('resolved ticket does not accept user replies', function () {
    $owner = supportHttpUser();
    $admin = supportHttpUser(['is_admin' => true]);
    $ticket = supportHttpTicket($owner);

    app(SupportTicketService::class)->changeStatus(
        $ticket,
        $admin,
        'resolved'
    );

    $this->actingAs($owner)
        ->post("/support/tickets/{$ticket->id}/reply", [
            'message' => 'This should be rejected',
        ])->assertForbidden();
});
