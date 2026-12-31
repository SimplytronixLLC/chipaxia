<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erp\DolibarrClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class QuotationApprovalController extends Controller
{
    public function approve(Request $request, int $quotation, DolibarrClient $client): RedirectResponse
    {
        $request->validate(['confirmed' => 'required|accepted']);
        abort_unless(config('erp.enabled') && config('erp.writes_enabled'), 503);
        $q = DB::transaction(function () use ($request, $quotation) {
            $q = DB::table('sales_quotations')->where('id', $quotation)->lockForUpdate()->first();
            abort_unless($q !== null, 404);
            abort_unless($q->status === 'draft' && $q->erp_sync_status === 'synced' && $q->tax_confirmed_at
                && $q->erp_validation_status === 'pending' && $q->erp_payload && $q->external_key && $q->erp_proposal_id, 409);
            DB::table('sales_quotations')->where('id', $quotation)->update([
                'approved_at' => now(), 'approved_by' => $request->user()->id,
                'erp_validation_status' => 'write_uncertain', 'updated_at' => now(),
            ]);
            DB::table('sales_quotation_events')->insert([
                'sales_quotation_id' => $quotation, 'actor_id' => $request->user()->id, 'event' => 'approval_authorized',
                'details' => json_encode(['uuid' => $q->external_key], JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            return $q;
        });
        try {
            $payload = json_decode($q->erp_payload, true, 512, JSON_THROW_ON_ERROR);
            $client->validateCustomerQuotation($q->external_key, $payload);
            $this->finish($quotation, $client, $request->user()->id);
        } catch (\Throwable) {
            return back()->withErrors(['approval' => 'Validation uncertain. Reconcile before any further action.']);
        }

        return redirect()->route('admin.quotations.index');
    }

    public function reconcile(Request $request, int $quotation, DolibarrClient $client): RedirectResponse
    {
        abort_unless(config('erp.enabled'), 503);
        try {
            $this->finish($quotation, $client, $request->user()->id);
        } catch (\Throwable) {
            return back()->withErrors(['approval' => 'Validated quotation could not be verified. No remote write attempted.']);
        }

        return redirect()->route('admin.quotations.index');
    }

    private function finish(int $id, DolibarrClient $client, int $actor): void
    {
        $q = DB::table('sales_quotations')->where('id', $id)->first();
        if (! $q || ! $q->approved_at || $q->erp_validation_status !== 'write_uncertain' || ! $q->erp_payload) {
            throw new RuntimeException('No pending approval.');
        }
        $saved = $client->customerQuotation($q->external_key);
        if (! $saved || ($saved['proposal_status'] ?? null) !== 1 || ($saved['proposal_id'] ?? null) !== (int) $q->erp_proposal_id
            || empty($saved['proposal_reference']) || str_starts_with($saved['proposal_reference'], '(PROV')) {
            throw new RuntimeException('Validation not confirmed.');
        }
        require_once base_path('integrations/dolibarr/CustomerQuotationVerifier.php');
        $draft = $saved;
        $draft['proposal_status'] = 0;
        \CustomerQuotationVerifier::verify(json_decode($q->erp_payload, true, 512, JSON_THROW_ON_ERROR), $draft, (int) $q->erp_proposal_id);
        DB::transaction(function () use ($q, $saved, $id, $actor) {
            $changed = DB::table('sales_quotations')->where('id', $id)->where('erp_validation_status', 'write_uncertain')
                ->where('external_key', $q->external_key)->where('status', 'draft')->update([
                    'status' => 'approved', 'erp_validation_status' => 'validated', 'erp_reference' => $saved['proposal_reference'],
                    'erp_validated_at' => now(), 'updated_at' => now(),
                ]);
            if ($changed !== 1) {
                throw new RuntimeException('Approval state changed.');
            }
            DB::table('sales_quotation_events')->insert([
                'sales_quotation_id' => $id, 'actor_id' => $actor, 'event' => 'erp_validated',
                'details' => json_encode(['reference' => $saved['proposal_reference']], JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        });
    }
}
