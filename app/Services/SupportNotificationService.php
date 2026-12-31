<?php

namespace App\Services;

use App\Mail\SupportTicketMail;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SupportNotificationService
{
    public function dispatch(int $eventId): void
    {
        try {
            if (DB::table('support_notification_outbox')->where('support_ticket_event_id', $eventId)->exists()) {
                return; // Snapshot events are processed exclusively by the outbox.
            }
            $this->selectRecipients($eventId);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private bool $capturing = false;

    public function capture(int $eventId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Snapshot capture requires a transaction.');
        }
        $capture = clone $this;
        $capture->capturing = true;
        $capture->selectRecipients($eventId);
        if (DB::table('support_notification_deliveries')->where('support_ticket_event_id', $eventId)->whereNotNull('payload')->exists()) {
            app(SupportNotificationOutboxService::class)->enqueue($eventId);
        }
    }

    private function selectRecipients(int $eventId): void
    {
        $event = SupportTicketEvent::query()
            ->find($eventId);

        if (! $event) {
            return;
        }

        $ticket = SupportTicket::query()
            ->find($event->support_ticket_id);

        if (! $ticket) {
            return;
        }

        $actor = User::query()->find($event->actor_id);
        $metadata = $event->metadata ?? [];

        $owner = User::query()
            ->whereKey($ticket->user_id)
            ->whereNotNull('email_verified_at')
            ->first();

        switch ($event->event) {
            case 'created':
                if ($owner) {
                    $this->deliver(
                        $event,
                        $ticket,
                        $owner,
                        'Support ticket received',
                        'Your support ticket has been received. Our support team will review your request.',
                        false
                    );
                }

                $this->notifyAdministrators(
                    $event,
                    $ticket,
                    'New support ticket',
                    'A new support ticket requires your attention.'
                );
                break;

            case 'reply_added':
                $message = $ticket->publicMessages()
                    ->whereKey($metadata['message_id'] ?? 0)
                    ->first();

                if (! $message || ! $actor) {
                    return;
                }

                if (
                    (bool) $actor->is_admin
                    && (int) $actor->id !== (int) $ticket->user_id
                ) {
                    if ($owner) {
                        $this->deliver(
                            $event,
                            $ticket,
                            $owner,
                            'Support team response',
                            'Our support team has responded to your ticket. Please sign in to review the response.',
                            false
                        );
                    }
                } elseif (
                    (int) $actor->id === (int) $ticket->user_id
                ) {
                    $this->notifyAdministrators(
                        $event,
                        $ticket,
                        'New customer response',
                        'A customer has responded to a support ticket.'
                    );
                }
                break;

            case 'assignment_changed':
                $adminId = $metadata['to'] ?? null;

                if (
                    $adminId
                    && (int) $adminId !== (int) ($metadata['from'] ?? 0)
                ) {
                    $this->notifyAdministrators(
                        $event,
                        $ticket,
                        'Support ticket assigned',
                        'A support ticket has been assigned to you.',
                        (int) $adminId
                    );
                }
                break;

            case 'status_changed':
                $status = $metadata['to'] ?? null;

                if ($status === 'reopened') {
                    $this->notifyAdministrators(
                        $event,
                        $ticket,
                        'Support ticket reopened',
                        'A previously resolved or closed ticket has been reopened.'
                    );

                    if (
                        $owner
                        && (int) $event->actor_id === (int) $owner->id
                    ) {
                        $this->deliver(
                            $event,
                            $ticket,
                            $owner,
                            'Support ticket reopened',
                            'Your support ticket has been reopened for further assistance.',
                            false
                        );
                    }
                }

                if (
                    $status === 'closed'
                    && (int) $event->actor_id === (int) $ticket->user_id
                ) {
                    $this->notifyAdministrators(
                        $event,
                        $ticket,
                        'Support ticket closed',
                        'A customer has closed their support ticket.'
                    );
                }

                if (
                    $owner
                    && (int) $event->actor_id !== (int) $owner->id
                    && in_array(
                        $status,
                        ['awaiting_user', 'resolved', 'closed', 'reopened'],
                        true
                    )
                ) {
                    $heading = match ($status) {
                        'awaiting_user' => 'Your response is required',
                        'resolved' => 'Support ticket resolved',
                        'closed' => 'Support ticket closed',
                        'reopened' => 'Support ticket reopened',
                    };

                    $text = match ($status) {
                        'awaiting_user' => 'Our support team requires additional information from you.',
                        'resolved' => 'Your support ticket has been marked as resolved. You may reopen it if further assistance is required.',
                        'closed' => 'Your support ticket has been closed.',
                        'reopened' => 'Your support ticket has been reopened for further review.',
                    };

                    $this->deliver(
                        $event,
                        $ticket,
                        $owner,
                        $heading,
                        $text,
                        false
                    );
                }
                break;

                // Internal notes and priority changes never send email.
            default:
                break;
        }
    }

    private function notifyAdministrators(
        SupportTicketEvent $event,
        SupportTicket $ticket,
        string $heading,
        string $text,
        ?int $specificAdmin = null
    ): void {
        $query = User::query()
            ->where('is_admin', true)
            ->whereNotNull('email_verified_at')
            ->where('id', '!=', $event->actor_id ?? 0);

        if ($specificAdmin !== null) {
            $query->whereKey($specificAdmin);
        } elseif ($ticket->assigned_to !== null) {
            $query->whereKey($ticket->assigned_to);
        }

        $query->chunkById(
            100,
            function ($admins) use (
                $event,
                $ticket,
                $heading,
                $text
            ) {
                foreach ($admins as $admin) {
                    $preferences = app(
                        AdminNotificationService::class
                    )->preferences($admin->id);

                    if (! ($preferences[$this->capturing ? 'support_email' : 'email'] ?? false)) {
                        continue;
                    }

                    $this->deliver(
                        $event,
                        $ticket,
                        $admin,
                        $heading,
                        $text,
                        true
                    );
                }
            }
        );
    }

    private function deliver(
        SupportTicketEvent $event,
        SupportTicket $ticket,
        User $recipient,
        string $heading,
        string $text,
        bool $admin
    ): void {
        if (! $recipient->hasVerifiedEmail()) {
            return;
        }

        if ($admin && ! (bool) $recipient->is_admin) {
            return;
        }

        if (
            ! $admin
            && (int) $recipient->id !== (int) $ticket->user_id
        ) {
            return;
        }

        $key = [
            'support_ticket_event_id' => $event->id,
            'user_id' => $recipient->id,
            'channel' => 'email',
        ];

        if ($this->capturing) {
            DB::table('support_notification_deliveries')->insertOrIgnore([
                ...$key,
                'status' => 'pending',
                'attempts' => 0,
                'payload' => json_encode([
                    'version' => 1,
                    'ticket_id' => $ticket->id,
                    'reference' => $ticket->reference,
                    'ticket_status' => $event->event === 'status_changed' ? ($event->metadata['to'] ?? $ticket->status) : $ticket->status,
                    'recipient_role' => $admin ? 'admin' : 'customer',
                    'heading' => $heading,
                    'notification_text' => $text,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        $inserted = DB::table(
            'support_notification_deliveries'
        )->insertOrIgnore([
            ...$key,
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! $inserted) {
            return;
        }

        $delivery = DB::table(
            'support_notification_deliveries'
        )->where($key);

        $claimed = (clone $delivery)
            ->where('status', 'pending')
            ->update([
                'status' => 'sending',
                'attempts' => 1,
                'attempted_at' => now(),
                'updated_at' => now(),
            ]);

        if (! $claimed) {
            return;
        }

        try {
            $path = $admin
                ? '/admin/support/'.$ticket->id
                : '/support/tickets/'.$ticket->id;

            $ticketUrl = rtrim(
                (string) config('app.url'),
                '/'
            ).$path;

            Mail::to($recipient->email)->send(
                new SupportTicketMail(
                    heading: $heading,
                    recipientName: $recipient->name,
                    reference: $ticket->reference,
                    ticketSubject: $ticket->subject,
                    ticketStatus: Str::headline($ticket->status),
                    notificationText: $text,
                    ticketUrl: $ticketUrl,
                )
            );
        } catch (Throwable $exception) {
            $delivery->update([
                'status' => 'failed',
                'error_code' => 'mail_transport_failure',
                'updated_at' => now(),
            ]);

            report($exception);

            return;
        }

        $delivery->update([
            'status' => 'sent',
            'sent_at' => now(),
            'error_code' => null,
            'updated_at' => now(),
        ]);
    }
}
