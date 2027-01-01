<?php

namespace App\Services;

use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupportTicketService
{
    /**
     * @param array<string, mixed> $data
     * @param array<\Illuminate\Http\UploadedFile> $files
     */
    public function create(User $user, array $data, array $files = []): SupportTicket
    {
        Gate::forUser($user)->authorize(
            'create',
            SupportTicket::class
        );

        $data = Validator::make($data, [
            'subject' => ['required', 'string', 'max:200'],
            'category' => [
                'required',
                Rule::in(SupportTicket::CATEGORIES),
            ],
            'priority' => [
                'required',
                Rule::in(SupportTicket::PRIORITIES),
            ],
            'message' => ['required', 'string', 'max:10000'],
        ])->validate();

        $attachmentService = app(SupportAttachmentService::class);
        $attachmentService->validateFiles($files);
        $storedAttachments = [];

        try {
            return DB::transaction(function () use (
                $user,
                $data,
                $files,
                $attachmentService,
                &$storedAttachments
            ) {
                $ticket = new SupportTicket([
                    'subject' => trim($data['subject']),
                    'category' => $data['category'],
                    'priority' => $data['priority'],
                ]);

                $ticket->user_id = $user->id;
                $ticket->reference = 'TMP-'.Str::uuid();
                $ticket->status = 'open';
                $ticket->last_reply_at = now();
                $ticket->user_read_at = now();
                $ticket->save();

                $ticket->reference = sprintf(
                    'CX-SUP-%s-%06d',
                    now()->format('Y'),
                    $ticket->id
                );

                $ticket->save();

                $message = $this->addMessage(
                    $ticket,
                    $user,
                    $data['message'],
                    false
                );

                $storedAttachments = $attachmentService->attach(
                    $message,
                    $user,
                    $files
                );

                $this->recordEvent(
                    $ticket,
                    $user,
                    'created',
                    ['status' => 'open']
                );

                return $ticket->refresh();
            });
        } catch (Throwable $exception) {
            $this->cleanupAttachments($storedAttachments);
            throw $exception;
        }
    }

    /** @param array<\Illuminate\Http\UploadedFile> $files */
    public function reply(
        SupportTicket $ticket,
        User $user,
        string $message,
        bool $internal = false,
        array $files = []
    ): SupportMessage {
        Validator::make(
            ['message' => $message],
            ['message' => ['required', 'string', 'max:10000']]
        )->validate();

        $attachmentService = app(SupportAttachmentService::class);
        $attachmentService->validateFiles($files);
        $storedAttachments = [];

        try {
            return DB::transaction(function () use (
                $ticket,
                $user,
                $message,
                $internal,
                $files,
                $attachmentService,
                &$storedAttachments
            ) {
                $ticket = SupportTicket::query()
                    ->lockForUpdate()
                    ->findOrFail($ticket->id);

                Gate::forUser($user)->authorize(
                    $internal ? 'internalNote' : 'reply',
                    $ticket
                );

                $reply = $this->addMessage(
                    $ticket,
                    $user,
                    $message,
                    $internal
                );

                $storedAttachments = $attachmentService->attach(
                    $reply,
                    $user,
                    $files
                );

                if (! $internal) {
                    $ticket->last_reply_at = now();

                    if ((bool) $user->is_admin) {
                        $ticket->admin_read_at = now();
                    } else {
                        $ticket->user_read_at = now();

                        if ($ticket->status === 'awaiting_user') {
                            $previous = $ticket->status;
                            $ticket->status = 'in_progress';

                            $this->recordEvent(
                                $ticket,
                                $user,
                                'status_changed',
                                [
                                    'from' => $previous,
                                    'to' => 'in_progress',
                                ]
                            );
                        }
                    }

                    $ticket->save();
                }

                $this->recordEvent(
                    $ticket,
                    $user,
                    $internal ? 'internal_note_added' : 'reply_added',
                    ['message_id' => $reply->id]
                );

                return $reply;
            });
        } catch (Throwable $exception) {
            $this->cleanupAttachments($storedAttachments);
            throw $exception;
        }
    }

    public function changeStatus(
        SupportTicket $ticket,
        User $user,
        string $status
    ): SupportTicket {
        return DB::transaction(function () use (
            $ticket,
            $user,
            $status
        ) {
            $ticket = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            if ((bool) $user->is_admin) {
                Gate::forUser($user)->authorize('manage', $ticket);
            } elseif ($status === 'reopened') {
                Gate::forUser($user)->authorize('reopen', $ticket);
            } elseif ($status === 'closed') {
                Gate::forUser($user)->authorize('close', $ticket);
            } else {
                Gate::forUser($user)->authorize('manage', $ticket);
            }

            $transitions = [
                'open' => ['in_progress', 'awaiting_user', 'resolved'],
                'in_progress' => ['awaiting_user', 'resolved'],
                'awaiting_user' => ['in_progress', 'resolved'],
                'resolved' => ['closed', 'reopened'],
                'closed' => ['reopened'],
                'reopened' => ['in_progress', 'awaiting_user', 'resolved'],
            ];

            $previous = $ticket->status;

            if ($previous === $status) {
                return $ticket;
            }

            if (! in_array(
                $status,
                $transitions[$previous] ?? [],
                true
            )) {
                throw ValidationException::withMessages([
                    'status' => 'This status transition is not allowed.',
                ]);
            }

            $ticket->status = $status;

            if ($status === 'resolved') {
                $ticket->resolved_at = now();
            }

            if ($status === 'closed') {
                $ticket->closed_at = now();
            }

            if ($status === 'reopened') {
                $ticket->resolved_at = null;
                $ticket->closed_at = null;
            }

            $ticket->save();

            $this->recordEvent(
                $ticket,
                $user,
                'status_changed',
                [
                    'from' => $previous,
                    'to' => $status,
                ]
            );

            return $ticket->refresh();
        });
    }

    public function assign(
        SupportTicket $ticket,
        User $actor,
        ?int $adminId
    ): SupportTicket {
        return DB::transaction(function () use (
            $ticket,
            $actor,
            $adminId
        ) {
            $ticket = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            Gate::forUser($actor)->authorize('manage', $ticket);

            if ($adminId !== null) {
                $valid = User::query()
                    ->whereKey($adminId)
                    ->where('is_admin', true)
                    ->whereNotNull('email_verified_at')
                    ->exists();

                if ($adminId < 0 || ! $valid) {
                    throw ValidationException::withMessages([
                        'assigned_to' => 'Select a verified administrator.',
                    ]);
                }
            }

            $previous = $ticket->assigned_to;
            $ticket->assigned_to = $adminId;
            $ticket->save();

            $this->recordEvent(
                $ticket,
                $actor,
                'assignment_changed',
                [
                    'from' => $previous,
                    'to' => $adminId,
                ]
            );

            return $ticket->refresh();
        });
    }

    public function changePriority(
        SupportTicket $ticket,
        User $actor,
        string $priority
    ): SupportTicket {
        Validator::make(
            ['priority' => $priority],
            ['priority' => [
                'required',
                Rule::in(SupportTicket::PRIORITIES),
            ]]
        )->validate();

        return DB::transaction(function () use (
            $ticket,
            $actor,
            $priority
        ) {
            $ticket = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            Gate::forUser($actor)->authorize('manage', $ticket);

            $previous = $ticket->priority;
            $ticket->priority = $priority;
            $ticket->save();

            $this->recordEvent(
                $ticket,
                $actor,
                'priority_changed',
                [
                    'from' => $previous,
                    'to' => $priority,
                ]
            );

            return $ticket->refresh();
        });
    }

    /** @param array<\App\Models\SupportAttachment> $attachments */
    private function cleanupAttachments(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            try {
                Storage::disk(
                    SupportAttachmentService::DISK
                )->delete($attachment->path);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function addMessage(
        SupportTicket $ticket,
        User $user,
        string $message,
        bool $internal
    ): SupportMessage {
        $reply = new SupportMessage([
            'message' => trim($message),
        ]);

        $reply->user_id = $user->id;
        $reply->is_internal = $internal;

        $ticket->messages()->save($reply);

        return $reply;
    }

    /** @param array<string, mixed> $metadata */
    private function recordEvent(
        SupportTicket $ticket,
        User $actor,
        string $event,
        array $metadata = []
    ): void {
        $record = new SupportTicketEvent([
            'event' => $event,
            'metadata' => $metadata,
        ]);

        $record->actor_id = $actor->id;

        $ticket->events()->save($record);

        if (in_array($event, [
            'created',
            'reply_added',
            'assignment_changed',
            'status_changed',
        ], true)) {
            $eventId = (int) $record->id;

            if (config('support.background_notifications')) {
                app(SupportNotificationService::class)->capture($eventId);

                return;
            }

            DB::afterCommit(static function () use ($eventId): void {
                try {
                    app(SupportNotificationService::class)
                        ->dispatch($eventId);
                } catch (Throwable $exception) {
                    try {
                        report($exception);
                    } catch (Throwable) {
                        // Never interrupt a committed ticket operation.
                    }
                }
            });
        }
    }
}
