<?php

use App\Models\User;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Services\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('support_private');
});

function attachmentTestUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'email_verified_at' => now(),
        'account_type' => 'buyer',
        'account_status' => 'approved',
        'is_admin' => false,
    ], $attributes));
}

function attachmentTestFile(
    string $name = 'report.txt'
): UploadedFile {
    return UploadedFile::fake()->createWithContent(
        $name,
        "Chipaxia support test report.\nRFQ validation."
    );
}

function attachmentTestPayload(): array
{
    return [
        'subject' => 'Attachment security test',
        'category' => 'technical',
        'priority' => 'normal',
        'message' => 'Please review the attached report.',
    ];
}

function attachmentTestTicket(
    User $user,
    bool $withAttachment = true
): SupportTicket {
    return app(SupportTicketService::class)->create(
        $user,
        attachmentTestPayload(),
        $withAttachment ? [attachmentTestFile()] : []
    );
}

function attachmentTestFirst(
    SupportTicket $ticket
): SupportAttachment {
    return $ticket->messages()
        ->firstOrFail()
        ->attachments()
        ->firstOrFail();
}

function attachmentTestUrl(
    SupportAttachment $attachment
): string {
    return route(
        'support.attachments.download',
        $attachment
    );
}

it('stores customer ticket attachments privately', function () {
    $user = attachmentTestUser();

    $response = $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => [attachmentTestFile()],
        ])
    );

    $response->assertSessionHasNoErrors();

    $ticket = SupportTicket::where(
        'user_id',
        $user->id
    )->firstOrFail();

    $response->assertRedirect(
        route('support.tickets.show', $ticket)
    );

    $attachment = attachmentTestFirst($ticket);

    expect($attachment->disk)
        ->toBe('support_private');

    expect($attachment->original_name)
        ->toBe('report.txt');

    Storage::disk('support_private')
        ->assertExists($attachment->path);

    expect($attachment->toArray())
        ->not->toHaveKeys(['disk', 'path']);
});

it('allows the ticket owner to download attachments', function () {
    $user = attachmentTestUser();
    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $response = $this->actingAs($user)
        ->get(attachmentTestUrl($attachment));

    $response->assertOk()
        ->assertDownload('report.txt')
        ->assertHeader(
            'Content-Type',
            'application/octet-stream'
        )
        ->assertHeader(
            'X-Content-Type-Options',
            'nosniff'
        );

    expect($response->streamedContent())
        ->toBe(
            Storage::disk('support_private')
                ->get($attachment->path)
        );
});

it('denies attachment downloads to other buyers', function () {
    $owner = attachmentTestUser();
    $other = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($owner)
    );

    $this->actingAs($other)
        ->get(attachmentTestUrl($attachment))
        ->assertForbidden();
});

it('denies attachment downloads to unrelated vendors', function () {
    $owner = attachmentTestUser();

    $vendor = attachmentTestUser([
        'account_type' => 'distributor',
    ]);

    $attachment = attachmentTestFirst(
        attachmentTestTicket($owner)
    );

    $this->actingAs($vendor)
        ->get(attachmentTestUrl($attachment))
        ->assertForbidden();
});

it('allows vendors to download their own attachments', function () {
    $vendor = attachmentTestUser([
        'account_type' => 'distributor',
    ]);

    $attachment = attachmentTestFirst(
        attachmentTestTicket($vendor)
    );

    $this->actingAs($vendor)
        ->get(attachmentTestUrl($attachment))
        ->assertOk()
        ->assertDownload('report.txt');
});

it('requires authentication for downloads', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $this->get(attachmentTestUrl($attachment))
        ->assertRedirect(route('login'));
});

it('requires verified email for downloads', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $user->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertRedirect(route('verification.notice'));
});

it('allows administrators to download customer files', function () {
    $user = attachmentTestUser();

    $admin = attachmentTestUser([
        'is_admin' => true,
    ]);

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $this->actingAs($admin)
        ->get(attachmentTestUrl($attachment))
        ->assertOk()
        ->assertDownload('report.txt');
});

it('allows attachments in customer replies', function () {
    $user = attachmentTestUser();
    $ticket = attachmentTestTicket($user, false);

    $this->actingAs($user)->post(
        "/support/tickets/{$ticket->id}/reply",
        [
            'message' => 'Additional information.',
            'attachments' => [
                attachmentTestFile('additional.txt'),
            ],
        ]
    )->assertSessionHasNoErrors();

    $message = $ticket->messages()
        ->latest('id')
        ->firstOrFail();

    expect($message->is_internal)->toBeFalse();

    $attachment = $message->attachments()
        ->firstOrFail();

    expect($attachment->original_name)
        ->toBe('additional.txt');

    Storage::disk('support_private')
        ->assertExists($attachment->path);
});

it('allows customers to download admin public reply files', function () {
    $user = attachmentTestUser();

    $admin = attachmentTestUser([
        'is_admin' => true,
    ]);

    $ticket = attachmentTestTicket($user, false);

    $this->actingAs($admin)->post(
        "/admin/support/{$ticket->id}/reply",
        [
            'message' => 'Public troubleshooting report.',
            'attachments' => [
                attachmentTestFile('public-report.txt'),
            ],
        ]
    )->assertSessionHasNoErrors();

    $message = $ticket->messages()
        ->latest('id')
        ->firstOrFail();

    expect($message->is_internal)->toBeFalse();

    $attachment = $message->attachments()
        ->firstOrFail();

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertOk()
        ->assertDownload('public-report.txt');
});

it('protects private note attachments from ticket owners', function () {
    $user = attachmentTestUser();

    $admin = attachmentTestUser([
        'is_admin' => true,
    ]);

    $ticket = attachmentTestTicket($user, false);

    $this->actingAs($admin)->post(
        "/admin/support/{$ticket->id}/note",
        [
            'message' => 'Private administrative investigation.',
            'attachments' => [
                attachmentTestFile('internal-report.txt'),
            ],
        ]
    )->assertSessionHasNoErrors();

    $message = $ticket->messages()
        ->latest('id')
        ->firstOrFail();

    expect($message->is_internal)->toBeTrue();

    $attachment = $message->attachments()
        ->firstOrFail();

    $this->actingAs($admin)
        ->get(attachmentTestUrl($attachment))
        ->assertOk();

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertForbidden();

    expect(
        $ticket->publicMessages()
            ->whereKey($message->id)
            ->exists()
    )->toBeFalse();
});

it('rejects unsupported file extensions', function () {
    $user = attachmentTestUser();

    $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => [
                attachmentTestFile('unsupported.exe'),
            ],
        ])
    )->assertSessionHasErrors('attachments.0');

    expect(SupportTicket::count())->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('rejects files with misleading extensions', function () {
    $user = attachmentTestUser();

    $tempPath = tempnam(sys_get_temp_dir(), 'chipaxia_');

    file_put_contents(
        $tempPath,
        'This is plain text, not a PNG image.'
    );

    $file = new UploadedFile(
        $tempPath,
        'fake-image.png',
        'image/png',
        UPLOAD_ERR_OK,
        true
    );

    expect($file->getMimeType())->toBe('text/plain');

    $this->beforeApplicationDestroyed(
        function () use ($tempPath) {
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }
    );

    $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => [$file],
        ])
    )->assertSessionHasErrors('attachments.0');

    expect(SupportTicket::count())->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('rejects attachments exceeding ten megabytes', function () {
    $user = attachmentTestUser();

    $file = UploadedFile::fake()
        ->create('oversized.txt', 10241, 'text/plain');

    $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => [$file],
        ])
    )->assertSessionHasErrors('attachments.0');

    expect(SupportTicket::count())->toBe(0);
});

it('rejects more than five attachments', function () {
    $user = attachmentTestUser();

    $files = [];

    for ($i = 1; $i <= 6; $i++) {
        $files[] = attachmentTestFile("report-{$i}.txt");
    }

    $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => $files,
        ])
    )->assertSessionHasErrors('attachments');

    expect(SupportTicket::count())->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('returns not found when the stored file is missing', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    Storage::disk('support_private')
        ->delete($attachment->path);

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertNotFound();
});

it('rejects attachments referencing an unexpected disk', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $attachment->forceFill([
        'disk' => 'public',
    ])->save();

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertNotFound();
});

it('rejects attachments referencing another message directory', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $other = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $attachment->forceFill([
        'path' => 'tickets/999999/messages/999999/'
            . basename($other->path),
    ])->save();

    Storage::disk('support_private')->put(
        $attachment->path,
        'Unexpected directory content'
    );

    $this->actingAs($user)
        ->get(attachmentTestUrl($attachment))
        ->assertNotFound();
});

it('prevents attachments on resolved customer tickets', function () {
    $user = attachmentTestUser();

    $admin = attachmentTestUser([
        'is_admin' => true,
    ]);

    $ticket = attachmentTestTicket($user, false);

    app(SupportTicketService::class)->changeStatus(
        $ticket,
        $admin,
        'resolved'
    );

    $this->actingAs($user)->post(
        "/support/tickets/{$ticket->id}/reply",
        [
            'message' => 'Attempted reply.',
            'attachments' => [attachmentTestFile()],
        ]
    )->assertForbidden();

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});


it('rejects mixed valid and invalid attachments', function () {
    $user = attachmentTestUser();

    $this->actingAs($user)->post(
        '/support/tickets',
        array_merge(attachmentTestPayload(), [
            'attachments' => [
                attachmentTestFile('valid.txt'),
                attachmentTestFile('invalid.exe'),
            ],
        ])
    )->assertSessionHasErrors('attachments.1');

    expect(SupportTicket::count())->toBe(0);

    expect(SupportAttachment::count())->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('preserves existing conversation when reply upload fails', function () {
    $user = attachmentTestUser();

    $ticket = attachmentTestTicket($user);

    $messageCount = $ticket->messages()->count();
    $attachmentCount = SupportAttachment::count();
    $eventCount = $ticket->events()->count();

    $existingFiles = Storage::disk(
        'support_private'
    )->allFiles();

    $this->actingAs($user)->post(
        "/support/tickets/{$ticket->id}/reply",
        [
            'message' => 'Invalid attachment submission.',
            'attachments' => [
                attachmentTestFile('valid.txt'),
                attachmentTestFile('invalid.exe'),
            ],
        ]
    )->assertSessionHasErrors('attachments.1');

    expect($ticket->messages()->count())
        ->toBe($messageCount);

    expect($ticket->events()->count())
        ->toBe($eventCount);

    expect(SupportAttachment::count())
        ->toBe($attachmentCount);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBe($existingFiles);
});

it('rolls back ticket creation and files when attachment persistence fails', function () {
    $user = attachmentTestUser();

    $attachmentModel = new SupportAttachment();

    $dispatcher = $attachmentModel->getEventDispatcher();

    $temporaryDispatcher = clone $dispatcher;

    SupportAttachment::setEventDispatcher(
        $temporaryDispatcher
    );

    $attempts = 0;

    SupportAttachment::creating(
        function () use (&$attempts) {
            $attempts++;

            if ($attempts === 2) {
                throw new RuntimeException(
                    'Simulated attachment persistence failure'
                );
            }
        }
    );

    try {
        expect(fn () =>
            app(SupportTicketService::class)->create(
                $user,
                attachmentTestPayload(),
                [
                    attachmentTestFile('first.txt'),
                    attachmentTestFile('second.txt'),
                ]
            )
        )->toThrow(
            RuntimeException::class,
            'Simulated attachment persistence failure'
        );
    } finally {
        SupportAttachment::setEventDispatcher(
            $dispatcher
        );
    }

    expect($attempts)->toBe(2);

    expect(SupportTicket::count())->toBe(0);

    expect(SupportAttachment::count())->toBe(0);

    expect(
        \App\Models\SupportMessage::count()
    )->toBe(0);

    expect(
        \App\Models\SupportTicketEvent::count()
    )->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('cleans uploaded files when ticket event persistence fails', function () {
    $user = attachmentTestUser();

    $model = new \App\Models\SupportTicketEvent();

    $dispatcher = $model->getEventDispatcher();

    \App\Models\SupportTicketEvent::setEventDispatcher(
        clone $dispatcher
    );

    \App\Models\SupportTicketEvent::creating(
        function () {
            throw new RuntimeException(
                'Simulated ticket event failure'
            );
        }
    );

    try {
        expect(fn () =>
            app(SupportTicketService::class)->create(
                $user,
                attachmentTestPayload(),
                [attachmentTestFile()]
            )
        )->toThrow(
            RuntimeException::class,
            'Simulated ticket event failure'
        );
    } finally {
        \App\Models\SupportTicketEvent::setEventDispatcher(
            $dispatcher
        );
    }

    expect(SupportTicket::count())->toBe(0);

    expect(SupportAttachment::count())->toBe(0);

    expect(
        \App\Models\SupportMessage::count()
    )->toBe(0);

    expect(
        Storage::disk('support_private')->allFiles()
    )->toBeEmpty();
});

it('prevents caching of private attachment downloads', function () {
    $user = attachmentTestUser();

    $attachment = attachmentTestFirst(
        attachmentTestTicket($user)
    );

    $response = $this->actingAs($user)
        ->get(attachmentTestUrl($attachment));

    $response->assertOk();

    $cacheControl = $response->headers->get(
        'Cache-Control'
    );

    expect($cacheControl)->toContain('private');
    expect($cacheControl)->toContain('no-store');

    $response->assertHeader(
        'X-Content-Type-Options',
        'nosniff'
    );
});
