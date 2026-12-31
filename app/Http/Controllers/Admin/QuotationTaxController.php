<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Quotations\QuotationTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuotationTaxController extends Controller
{
    public function update(Request $request, int $quotation): RedirectResponse
    {
        $data = $request->validate([
            'confirmed' => 'required|accepted',
            'rates' => 'required|array|min:1|max:100',
            'rates.*' => 'required|string|max:6',
        ]);
        DB::transaction(function () use ($request, $quotation, $data) {
            $quote = DB::table('sales_quotations')->where('id', $quotation)->lockForUpdate()->first();
            abort_unless($quote !== null, 404);
            abort_unless($quote->status === 'draft' && $quote->erp_sync_status === 'pending'
                && $quote->external_key === null && $quote->erp_proposal_id === null, 409);
            $lines = DB::table('sales_quotation_lines')->where('sales_quotation_id', $quotation)->lockForUpdate()->get();
            if ($lines->isEmpty() || count($data['rates']) !== $lines->count()) {
                throw ValidationException::withMessages(['rates' => 'Select tax for every line.']);
            }
            $audit = [];
            foreach ($lines as $line) {
                try {
                    $rate = QuotationTax::rateBasisPoints($data['rates'][$line->id] ?? '');
                    $totals = QuotationTax::line((int) $line->unit_price_scaled, (int) $line->quantity, $rate, true);
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['rates.'.$line->id => $e->getMessage()]);
                }
                DB::table('sales_quotation_lines')->where('id', $line->id)->update([
                    'tax_rate_basis_points' => $rate, 'updated_at' => now(),
                ]);
                $audit[] = ['line_id' => $line->id, 'rate_basis_points' => $rate] + $totals;
            }
            DB::table('sales_quotations')->where('id', $quotation)->update([
                'tax_confirmed_at' => now(), 'tax_confirmed_by' => $request->user()->id, 'updated_at' => now(),
            ]);
            DB::table('sales_quotation_events')->insert([
                'sales_quotation_id' => $quotation, 'actor_id' => $request->user()->id,
                'event' => 'tax_confirmed', 'details' => json_encode($audit, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.quotations.index');
    }
}
