<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MobileAdminController extends Controller
{
    public function index(): \Symfony\Component\HttpFoundation\Response
    {
        return $this->page('Admin/Mobile/Home', ['modules' => $this->navigation()]);
    }

    public function summary(AdminNotificationService $notifications): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'counts' => $notifications->counts(),
            'quotations' => DB::table('sales_quotations')->where('status', 'draft')->count(),
            'orders' => DB::table('vendor_orders')->count(),
            'tickets' => DB::table('support_tickets')->whereNotIn('status', ['resolved', 'closed'])->count(),
            'as_of' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private const MODULES = [
        'rfqs' => ['RFQs', 'sourcing_requests', ['reference', 'company', 'part_number', 'quantity', 'status', 'needed_by']],
        'quotations' => ['Quotations', 'sales_quotations', ['erp_reference', 'customer_company', 'status', 'currency', 'valid_until']],
        'orders' => ['Vendor orders', 'vendor_orders', ['erp_order_reference', 'quantity', 'status', 'carrier', 'tracking_number', 'inspection_status']],
        'buyers' => ['Buyers', 'users', ['name', 'company', 'account_status']],
        'vendors' => ['Vendors', 'users', ['name', 'company', 'account_type', 'account_status']],
        'finance' => ['Vendor finance', 'vendor_finance_records', ['invoice_reference', 'amount_cents', 'paid_cents', 'due_date']],
        'inventory' => ['Stock submissions', 'stock_submissions', ['part_number', 'manufacturer', 'quantity', 'status']],
        'catalog' => ['Parts catalog', 'parts', ['part_number', 'manufacturer', 'category', 'lifecycle_status']],
        'alternates' => ['Alternate candidates', 'alternate_candidates', ['original_part_id', 'candidate_part_id', 'score', 'compatibility', 'status']],
        'network' => ['Vendor invitations', 'vendor_invitations', ['user_id', 'sourcing_request_id', 'status']],
        'support' => ['Support tickets', 'support_tickets', ['reference', 'subject', 'priority', 'status', 'category']],
        'knowledge' => ['Knowledge base', 'help_articles', ['title', 'category', 'audience', 'published']],
        'erp' => ['ERP synchronization', 'erp_rfq_sync_runs', ['sourcing_request_id', 'status', 'reason_code', 'finished_at']],
        'health' => ['ERP API health', 'erp_api_logs', ['operation', 'outcome', 'http_status', 'duration_ms']],
        'deliveries' => ['Support delivery', 'support_notification_deliveries', ['status', 'attempts', 'error_code']],
    ];

    /** @return list<array{key: string, label: string}> */
    private function navigation(): array
    {
        return array_map(fn ($key) => ['key' => $key, 'label' => self::MODULES[$key][0]], array_keys(self::MODULES));
    }

    /** @param array<string, mixed> $props */
    private function page(string $component, array $props): \Symfony\Component\HttpFoundation\Response
    {
        $response = Inertia::render($component, $props)->toResponse(request());
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function module(Request $request, string $module): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(isset(self::MODULES[$module]), 404);
        [$label, $table, $columns] = self::MODULES[$module];
        $query = DB::table($table)->select(['id', ...$columns]);
        if ($module === 'buyers') {
            $query->where('account_type', 'buyer')->where('is_admin', false);
        }
        if ($module === 'vendors') {
            $query->whereIn('account_type', ['distributor', 'stockist'])->where('is_admin', false);
        }
        $search = $request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        if ($search !== '') {
            $query->where($columns[0], 'like', '%'.$search.'%');
        }

        return $this->page('Admin/Mobile/Module', ['modules' => $this->navigation(), 'module' => $module, 'label' => $label, 'columns' => $columns, 'records' => $query->orderByDesc('id')->simplePaginate(20)->withQueryString(), 'q' => $search]);
    }
}
