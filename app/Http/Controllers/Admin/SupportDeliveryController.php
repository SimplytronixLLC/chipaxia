<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SupportNotificationOutboxService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SupportDeliveryController extends Controller
{
    public function index(): \Inertia\Response
    {
        return Inertia::render('Admin/Support/Deliveries', [
            'deliveries' => DB::table('support_notification_deliveries')->whereIn('status', ['failed', 'uncertain', 'cancelled', 'pending', 'sending'])->select('id', 'support_ticket_event_id', 'user_id', 'status', 'attempts', 'error_code', 'updated_at')->latest('id')->paginate(30),
            'outbox' => app(SupportNotificationOutboxService::class)->summary(),
        ]);
    }
}
