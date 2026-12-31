<?php

namespace App\Services;

use App\Mail\SupportTicketMail;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SupportNotificationProcessor
{
    /** @return array<string, int> */
    public function run(int $limit = 25): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('Notification processing must run outside transactions.');
        }
        $outbox = app(SupportNotificationOutboxService::class);
        $outbox->markInterrupted();
        DB::table('support_notification_deliveries')->where('status', 'sending')
            ->whereNotNull('payload')->where('attempted_at', '<=', now()->subHour())
            ->update(['status' => 'uncertain', 'uncertain_at' => now(), 'error_code' => 'sending_interrupted', 'updated_at' => now()]);
        foreach ($outbox->pendingIds($limit) as $id) {
            if (! $outbox->claim($id)) {
                continue;
            }
            try {
                $eventId = DB::table('support_notification_outbox')->where('id', $id)->value('support_ticket_event_id');
                $rows = DB::table('support_notification_deliveries')->where('support_ticket_event_id', $eventId)->whereNotNull('payload');
                foreach ((clone $rows)->where('status', 'pending')->lazyById(100) as $row) {
                    if (! DB::table('support_notification_outbox')->where('id', $id)->where('status', 'processing')->exists()) {
                        break;
                    }
                    $this->send($row);
                }
                if ((clone $rows)->whereIn('status', ['pending', 'sending', 'failed', 'uncertain'])->exists()) {
                    $outbox->fail($id, 'delivery_requires_review');
                } else {
                    $outbox->complete($id);
                }
            } catch (Throwable $e) {
                $outbox->fail($id);
                report($e);
            }
        }

        return $outbox->summary();
    }

    private function send(\stdClass $row): void
    {
        $query = DB::table('support_notification_deliveries')->where('id', $row->id);
        $p = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
        $user = User::find((int) $row->user_id);
        $ticket = SupportTicket::find((int) $p['ticket_id']);
        $admin = $p['recipient_role'] === 'admin';
        $eligible = $user !== null && $ticket !== null && $user->hasVerifiedEmail()
            && Gate::forUser($user)->allows('view', $ticket)
            && ($admin ? ($user->is_admin && app(AdminNotificationService::class)->preferences($user->id)['support_email']) : (int) $ticket->user_id === (int) $user->id);
        if ($user === null || $ticket === null || ! $eligible) {
            $query->where('status', 'pending')->update(['status' => 'cancelled', 'cancelled_at' => now(), 'error_code' => 'recipient_ineligible', 'updated_at' => now()]);

            return;
        }
        if (! (clone $query)->where('status', 'pending')->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'attempted_at' => now(), 'updated_at' => now()])) {
            return;
        }
        try {
            Mail::to($user->email)->send(new SupportTicketMail(
                heading: $p['heading'], recipientName: $user->name, reference: $p['reference'],
                ticketSubject: 'Support request', ticketStatus: Str::headline($p['ticket_status']),
                notificationText: $p['notification_text'],
                ticketUrl: rtrim((string) config('app.url'), '/').($admin ? '/admin/support/' : '/support/tickets/').$ticket->id,
            ));
        } catch (Throwable $e) {
            (clone $query)->where('status', 'sending')->update(['status' => 'uncertain', 'uncertain_at' => now(), 'error_code' => 'mail_transport_uncertain', 'updated_at' => now()]);
            report($e);

            return;
        }
        (clone $query)->where('status', 'sending')->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
    }
}
