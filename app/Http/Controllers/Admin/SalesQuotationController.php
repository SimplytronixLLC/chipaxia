<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SourcingRequest;
use App\Services\Quotations\QuotationPricing as Pricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SalesQuotationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Quotations/Index', [
            'rfqs' => SourcingRequest::whereIn('status', ['open', 'sourcing', 'quoted'])->latest('id')->limit(100)->get(['id', 'reference', 'company', 'contact_name', 'contact_email', 'country_code', 'part_number', 'manufacturer', 'quantity']),
            'suppliers' => DB::table('erp_supplier_mappings')->orderBy('supplier_name')->get(['supplier_reference', 'supplier_name', 'erp_supplier_code', 'active']),
            'quotations' => DB::table('sales_quotations')->latest('id')->limit(100)->get()->map(function ($quote) {
                $quote->lines = DB::table('sales_quotation_lines')->where('sales_quotation_id', $quote->id)->orderBy('position')->get(['id', 'part_number', 'manufacturer', 'quantity', 'date_code', 'lead_time', 'part_condition', 'packaging', 'unit_price_scaled', 'tax_rate_basis_points']);
                $quote->pdf_ready = $quote->status === 'approved' && $quote->external_key
                    && Storage::disk('local')->exists('private-quotation-pdfs/'.$quote->external_key.'.pdf');
                $event = DB::table('sales_quotation_events')->where('sales_quotation_id', $quote->id)->where('event', 'pdf_generated')->latest('id')->first();
                $quote->pdf_sha256 = $event ? (json_decode($event->details, true)['sha256'] ?? null) : null;
                $quote->email_status = DB::table('quotation_email_deliveries')->where('sales_quotation_id', $quote->id)->value('status');
                $quote->email_enabled = (bool) config('erp.quotation_email_enabled', false);
                $quote->rfq_reference = $quote->erp_payload ? (json_decode($quote->erp_payload, true)['rfq_reference'] ?? null) : null;
                $quote->rfq_reference ??= DB::table('sourcing_requests')->where('id', $quote->sourcing_request_id)->value('reference');
                $link = DB::table('erp_rfq_links')
                    ->where('sourcing_request_id', $quote->sourcing_request_id)
                    ->first();

                $rfq = DB::table('sourcing_requests')
                    ->where('id', $quote->sourcing_request_id)
                    ->first();

                $quote->erp_customer_ready = (bool) (
                    $rfq && $link
                    && $link->status === 'synced'
                    && $link->erp_thirdparty_id
                    && $link->erp_contact_id
                    && $quote->customer_company === $rfq->company
                    && $quote->customer_email === $rfq->contact_email
                    && $quote->customer_name === $rfq->contact_name
                    && $quote->country_code === $rfq->country_code
                );

                $quote->erp_queue_enabled = (bool) (
                    config('erp.enabled')
                    && config('erp.writes_enabled')
                    && config('queue.connections.database.driver') === 'database'
                    && (config('queue.connections.database.connection') ?: config('database.default')) === config('database.default')
                );

                $quote->erp_customer_status = $link->status ?? 'missing';

                unset($quote->erp_payload);

                return $quote;
            }),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rfq_id' => 'required|integer|exists:sourcing_requests,id',
            'currency' => 'required|in:USD',
            'valid_until' => 'required|date_format:Y-m-d|after_or_equal:today',
            'payment_terms' => 'nullable|string|max:2000',
            'delivery_terms' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1|max:100',
            'lines.*' => 'array:part_number,manufacturer,quantity,date_code,lead_time,part_condition,packaging,supplier_reference,cost,price,offers,selected_offer,supplier_offer_record_id',
            'lines.*.supplier_offer_record_id' => 'nullable|integer|exists:supplier_offer_records,id',
            'lines.*.offers' => 'nullable|array|max:30',
            'lines.*.offers.*' => 'array:supplier_reference,manufacturer,quantity,date_code,lead_time,part_condition,packaging,cost',
            'lines.*.offers.*.supplier_reference' => 'required|string|max:150',
            'lines.*.offers.*.manufacturer' => 'required|string|max:150',
            'lines.*.offers.*.quantity' => 'required|integer|min:1|max:1000000',
            'lines.*.offers.*.date_code' => 'required|string|max:80',
            'lines.*.offers.*.lead_time' => 'required|string|max:100',
            'lines.*.offers.*.part_condition' => 'required|in:Original New,NOS,Original New - Open Packaging,Refurbished,Used/Pulled,Other',
            'lines.*.offers.*.packaging' => 'nullable|string|max:100',
            'lines.*.offers.*.cost' => 'required|string|max:12',
            'lines.*.selected_offer' => 'nullable|integer|min:0|max:29',
            'lines.*.part_number' => 'required|string|max:150',
            'lines.*.manufacturer' => 'required|string|max:150',
            'lines.*.quantity' => 'required|integer|min:1|max:1000000',
            'lines.*.date_code' => 'required|string|max:80',
            'lines.*.lead_time' => 'required|string|max:100',
            'lines.*.part_condition' => 'required|in:Original New,NOS,Original New - Open Packaging,Refurbished,Used/Pulled,Other',
            'lines.*.packaging' => 'nullable|string|max:100',
            'lines.*.supplier_reference' => 'nullable|string|max:150',
            'lines.*.cost' => 'required|string|max:12',
            'lines.*.price' => 'required|string|max:12',
        ]);
        $lines = [];
        $offerSnapshots = [];
        foreach ($data['lines'] as $i => $line) {
            $offers = array_values($line['offers'] ?? []);
            $selected = $line['selected_offer'] ?? null;
            if ($offers) {
                if ($selected === null || ! isset($offers[$selected]) || (int) $offers[$selected]['quantity'] < (int) $line['quantity']) {
                    throw ValidationException::withMessages(["lines.$i.selected_offer" => 'Select a supplier with sufficient quantity.']);
                }
                $offer = $offers[$selected];
                $line['packaging'] = $offer['packaging'] ?? null;
                foreach (['supplier_reference', 'manufacturer', 'date_code', 'lead_time', 'part_condition', 'cost'] as $key) {
                    $line[$key] = $offer[$key];
                }
            } elseif ($selected !== null) {
                throw ValidationException::withMessages(["lines.$i.selected_offer" => 'Invalid supplier selection.']);
            }
            foreach ($offers as $j => $offer) {
                try {
                    $offers[$j]['unit_cost_scaled'] = Pricing::parseUnit($offer['cost']);
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(["lines.$i.offers.$j.cost" => $e->getMessage()]);
                }
                unset($offers[$j]['cost']);
            }
            $offerSnapshots[] = ['offers' => $offers, 'selected' => $selected];
            unset($line['offers'],$line['selected_offer']);
            try {
                $cost = Pricing::parseUnit($line['cost']);
                $price = Pricing::parseUnit($line['price']);
                Pricing::line($cost, $price, (int) $line['quantity']);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(["lines.$i.price" => $e->getMessage()]);
            }
            unset($line['cost'],$line['price']);
            $lines[] = $line + ['position' => $i + 1, 'unit_cost_scaled' => $cost, 'unit_price_scaled' => $price, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($data, $lines, $request, $offerSnapshots) {
            $rfq = SourcingRequest::findOrFail((int) $data['rfq_id']);
            if (! in_array($rfq->status, ['open', 'sourcing', 'quoted'], true) || ! preg_match('/^[A-Z]{2}$/', (string) $rfq->country_code) || ! filter_var($rfq->contact_email, FILTER_VALIDATE_EMAIL) || ! trim((string) $rfq->company) || ! trim((string) $rfq->contact_name)) {
                throw ValidationException::withMessages(['rfq_id' => 'Select an active RFQ with complete customer identity.']);
            }
            $id = DB::table('sales_quotations')->insertGetId([
                'sourcing_request_id' => $rfq->id, 'created_by' => $request->user()->id, 'status' => 'draft',
                'currency' => $data['currency'], 'valid_until' => $data['valid_until'],
                'customer_company' => $rfq->company, 'customer_name' => $rfq->contact_name, 'customer_email' => $rfq->contact_email, 'country_code' => $rfq->country_code,
                'payment_terms' => $data['payment_terms'] ?? null, 'delivery_terms' => $data['delivery_terms'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as $i => $line) {
                $line['packaging'] = $line['packaging'] ?? null;
                $offerId = $line['supplier_offer_record_id'] ?? null;
                if ($offerId !== null) {
                    $offer = DB::table('supplier_offer_records')->where('id', $offerId)->lockForUpdate()->first();
                    if (! $offer || (int) $offer->sourcing_request_id !== (int) $rfq->id || $offer->currency !== 'USD'
                        || $offer->part_number !== $line['part_number']
                        || (int) $offer->requested_quantity !== (int) $line['quantity']
                        || (int) $offer->available_quantity < (int) $line['quantity']) {
                        throw ValidationException::withMessages(["lines.$i.supplier_offer_record_id" => 'Saved offer does not match this RFQ line.']);
                    }
                    foreach (['supplier_reference', 'manufacturer', 'date_code', 'lead_time', 'part_condition', 'packaging', 'unit_cost_scaled'] as $field) {
                        if ((string) $line[$field] !== (string) $offer->$field) {
                            throw ValidationException::withMessages(["lines.$i.supplier_offer_record_id" => 'Saved offer details changed or do not match. Reload and finalize again.']);
                        }
                        $line[$field] = $offer->$field;
                    }
                } elseif (! empty($offerSnapshots[$i]['offers'])) {
                    throw ValidationException::withMessages(["lines.$i.supplier_offer_record_id" => 'Finalize a saved supplier offer.']);
                }
                DB::table('sales_quotation_lines')->insert($line + ['sales_quotation_id' => $id]);
            }
            DB::table('sales_quotation_events')->insert(['sales_quotation_id' => $id, 'actor_id' => $request->user()->id, 'event' => 'draft_created', 'details' => json_encode(['supplier_offers' => $offerSnapshots, 'currency' => $data['currency']], JSON_THROW_ON_ERROR), 'created_at' => now()]);
        });

        return redirect()->route('admin.quotations.index');
    }
}
