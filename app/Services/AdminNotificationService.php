<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AdminNotificationService
{
    public const DEFAULTS = ['desktop' => false, 'sound' => false, 'email' => false, 'digest' => false, 'auto_refresh' => true, 'support_email' => false];

    public const LABELS = ['uncertain' => 'Unresolved ERP writes', 'failed' => 'Failed synchronization', 'delayed' => 'Delayed jobs', 'approvals' => 'Contact approvals', 'reviews' => 'Identity reviews', 'skipped' => 'Skipped RFQs', 'legacy' => 'RFQs without history', 'rfqs' => 'Open RFQs', 'overdue_rfqs' => 'RFQs awaiting quotation over 24 hours', 'accounts' => 'Pending account approvals', 'support' => 'Unread support tickets', 'support_delivery' => 'Support delivery issues'];

    /**
     * @return array<string, mixed>
     */
    public function counts(): array
    {
        $latest = DB::table('erp_rfq_sync_runs as runs')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_sync_runs as newer')->whereColumn('newer.sourcing_request_id', 'runs.sourcing_request_id')->whereColumn('newer.id', '>', 'runs.id'));
        $unmapped = (clone $latest)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_links as links')->whereColumn('links.sourcing_request_id', 'runs.sourcing_request_id'));
        $open = DB::table('sourcing_requests')->whereIn('status', ['open', 'sourcing']);

        return [
            'approvals' => (clone $unmapped)->where('runs.status', 'review')->where('runs.reason_code', 'new_contact_requires_company_approval')->count(),
            'reviews' => (clone $latest)->where('runs.status', 'review')->where(fn ($q) => $q->whereNull('runs.reason_code')->orWhere('runs.reason_code', '!=', 'new_contact_requires_company_approval'))->count(),
            'failed' => (clone $latest)->where('runs.status', 'failed')->count(),
            'delayed' => (clone $latest)->whereIn('runs.status', ['queued', 'processing'])->where('runs.updated_at', '<', now()->subMinutes(15))->count(),
            'uncertain' => DB::table('erp_rfq_links')->whereIn('status', ['creating_company', 'creating_contact', 'write_uncertain'])->count(),
            'skipped' => (clone $unmapped)->where('runs.status', 'skipped')->count(),
            'legacy' => DB::table('sourcing_requests as rfq')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_sync_runs as runs')->whereColumn('runs.sourcing_request_id', 'rfq.id'))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('erp_rfq_links as links')->whereColumn('links.sourcing_request_id', 'rfq.id'))->count(),
            'rfqs' => (clone $open)->count(),
            'overdue_rfqs' => (clone $open)->where('created_at', '<', now()->subDay())->count(),
            'support' => DB::table('support_tickets')->whereNotNull('last_reply_at')->where(fn ($q) => $q->whereNull('admin_read_at')->orWhereColumn('last_reply_at', '>', 'admin_read_at'))->count(),
            'support_delivery' => DB::table('support_notification_deliveries')->whereIn('status', ['failed', 'uncertain'])->count(),
            'accounts' => DB::table('users')->where('is_admin', false)->where('account_status', 'pending')->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preferences(int $id): array
    {
        $row = DB::table('admin_notification_preferences')->where('user_id', $id)->first();

        return array_map(fn ($key) => $row ? (bool) $row->$key : self::DEFAULTS[$key], array_combine(array_keys(self::DEFAULTS), array_keys(self::DEFAULTS)));
    }

    /**
     * @param array<string, mixed> $counts
     */
    public function capture(int $id, array $counts): void
    {
        Cache::lock('admin-notices:'.$id, 30)->block(3, function () use ($id, $counts) {
            DB::transaction(function () use ($id, $counts) {
                foreach ($counts as $category => $count) {
                    $last = DB::table('admin_notification_events')->where('user_id', $id)->where('category', $category)->latest('id')->first();
                    if ((! $last && $count === 0) || ($last && (int) $last->count === $count)) {
                        continue;
                    }
                    DB::table('admin_notification_events')->insert(['user_id' => $id, 'category' => $category, 'count' => $count, 'read_at' => $count === 0 ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        });
    }

    /**
     * @param array<string, mixed> $counts
     */
    public function deliver(User $user, array $counts, string $kind): void
    {
        $slot = $kind.':'.($kind === 'digest' ? now()->toDateString() : now()->format('Y-m-d-H'));
        if (! DB::table('admin_notification_deliveries')->insertOrIgnore(['user_id' => $user->id, 'slot' => $slot, 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()])) {
            return;
        }
        try {
            $lines = [];
            foreach ($counts as $key => $count) {
                if ($count > 0) {
                    $lines[] = self::LABELS[$key].': '.$count;
                }
            }
            Mail::raw("Outstanding Chipaxia tasks:\n".implode("\n", $lines)."\n\nOpen the admin console to review.", fn ($m) => $m->to($user->email)->subject('Chipaxia admin '.$kind));
            $status = 'sent';
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
        }
        DB::table('admin_notification_deliveries')->where('user_id', $user->id)->where('slot', $slot)->update(['status' => $status, 'updated_at' => now()]);
    }
}
