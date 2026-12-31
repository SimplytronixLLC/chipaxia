<?php

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function adminSupportUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'is_admin' => false,
        'account_type' => 'buyer',
        'account_status' => 'approved',
        'email_verified_at' => now(),
    ], $attributes));
}

function adminSupportTicket(User $user): SupportTicket
{
    return app(SupportTicketService::class)->create($user, [
        'subject' => 'RFQ submission assistance',
        'category' => 'technical',
        'priority' => 'normal',
        'message' => 'Please assist with my RFQ.',
    ]);
}

test('guest cannot access admin support', function () {
    $this->get('/admin/support')
        ->assertRedirect(route('login'));
});

test('buyer cannot access admin support', function () {
    $buyer = adminSupportUser();

    $this->actingAs($buyer)
        ->get('/admin/support')
        ->assertForbidden();
});

test('vendor cannot access admin support', function () {
    $vendor = adminSupportUser([
        'account_type' => 'distributor',
    ]);

    $this->actingAs($vendor)
        ->get('/admin/support')
        ->assertForbidden();
});

test('unverified administrator cannot access admin support', function () {
    $admin = adminSupportUser([
        'is_admin' => true,
        'email_verified_at' => null,
    ]);

    $this->actingAs($admin)
        ->get('/admin/support')
        ->assertRedirect(route('verification.notice'));
});

test('administrator can view all support tickets', function () {
    $admin = adminSupportUser(['is_admin' => true]);

    adminSupportTicket(adminSupportUser());
    adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->get('/admin/support')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Support/Index', false)
            ->has('tickets.data', 2)
        );
});

test('administrator can view ticket details', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->get("/admin/support/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Support/Show', false)
            ->where('ticket.id', $ticket->id)
            ->has('messages.data', 1)
        );
});

test('buyer cannot perform administrative ticket actions', function () {
    $buyer = adminSupportUser();
    $ticket = adminSupportTicket($buyer);

    $actions = [
        'reply' => ['message' => 'Unauthorized reply'],
        'note' => ['message' => 'Unauthorized note'],
        'status' => ['status' => 'resolved'],
        'priority' => ['priority' => 'urgent'],
        'assign' => ['assigned_to' => $buyer->id],
    ];

    $this->actingAs($buyer)
        ->get("/admin/support/{$ticket->id}")
        ->assertForbidden();

    foreach ($actions as $action => $payload) {
        $this->actingAs($buyer)
            ->post("/admin/support/{$ticket->id}/{$action}", $payload)
            ->assertForbidden();
    }
});

test('administrator can send public reply', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/reply", [
            'message' => 'We are investigating your request.',
        ])
        ->assertRedirect(route('admin.support.show', $ticket));

    $this->assertDatabaseHas('support_messages', [
        'support_ticket_id' => $ticket->id,
        'user_id' => $admin->id,
        'message' => 'We are investigating your request.',
        'is_internal' => false,
    ]);
});

test('administrator can create private internal note', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/note", [
            'message' => 'Internal investigation details.',
        ])
        ->assertRedirect(route('admin.support.show', $ticket));

    $this->assertDatabaseHas('support_messages', [
        'support_ticket_id' => $ticket->id,
        'message' => 'Internal investigation details.',
        'is_internal' => true,
    ]);

    expect($ticket->publicMessages()->count())->toBe(1);
});

test('administrator can update ticket priority', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/priority", [
            'priority' => 'urgent',
        ])
        ->assertRedirect();

    expect($ticket->fresh()->priority)->toBe('urgent');
});

test('administrator can resolve a ticket', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/status", [
            'status' => 'resolved',
        ])
        ->assertRedirect();

    expect($ticket->fresh()->status)->toBe('resolved');
    expect($ticket->fresh()->resolved_at)->not->toBeNull();
});

test('administrator can assign a ticket to another administrator', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $assignee = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/assign", [
            'assigned_to' => $assignee->id,
        ])
        ->assertRedirect();

    expect((int) $ticket->fresh()->assigned_to)
        ->toBe($assignee->id);
});

test('administrator cannot assign ticket to a buyer', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $buyer = adminSupportUser();
    $ticket = adminSupportTicket($buyer);

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/assign", [
            'assigned_to' => $buyer->id,
        ])
        ->assertSessionHasErrors('assigned_to');

    expect($ticket->fresh()->assigned_to)->toBeNull();
});

test('administrator cannot use invalid ticket priority', function () {
    $admin = adminSupportUser(['is_admin' => true]);
    $ticket = adminSupportTicket(adminSupportUser());

    $this->actingAs($admin)
        ->post("/admin/support/{$ticket->id}/priority", [
            'priority' => 'invalid',
        ])
        ->assertSessionHasErrors('priority');

    expect($ticket->fresh()->priority)->toBe('normal');
});

test('administrator can filter tickets by priority', function () {
    $admin = adminSupportUser(['is_admin' => true]);

    $urgent = adminSupportTicket(adminSupportUser());
    adminSupportTicket(adminSupportUser());

    app(SupportTicketService::class)->changePriority(
        $urgent,
        $admin,
        'urgent'
    );

    $this->actingAs($admin)
        ->get('/admin/support?priority=urgent')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Support/Index', false)
            ->has('tickets.data', 1)
            ->where('tickets.data.0.id', $urgent->id)
        );
});
