<?php

namespace App\Http\Controllers;

use App\Jobs\SyncRfqToErp;
use App\Mail\InquiryMail;
use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use App\Support\ChipaxiaPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SourcingRequestController extends Controller
{
    public function create(Request $request): Response
    {
        $partNumber = strtoupper(trim((string) $request->query('part', '')));
        $part = $partNumber !== ''
            ? Part::where('part_number', 'like', $partNumber)->first()
            : null;

        $lot = StockOffer::active()->where('lot_code', (string) $request->query('lot', ''))->first();

        return Inertia::render('Rfq/Create', [
            'prefill' => [
                'part_number' => $part->part_number ?? $partNumber,
                'manufacturer' => $part->manufacturer ?? '',
                'quantity' => $request->query('qty'),
                'notes' => $lot ? "Regarding lot {$lot->lot_code}." : '',
            ],
            'matched_part' => $part ? ChipaxiaPresenter::part($part, $request->user()?->id) : null,
            'lifecycle_needs' => ['eol', 'obsolete', 'hard_to_find', 'excess_recovery', 'cost_reduction'],
            'countries' => $this->countries(),
            'urgencies' => ['standard', 'urgent', 'production_stop'],
        ]);
    }

    /** @return array<string, string> */
    private function countries(): array
    {
        $countries = [];
        foreach (\ResourceBundle::getLocales('') ?: [] as $locale) {
            $code = \Locale::getRegion($locale);
            if (preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['ZZ', 'XA', 'XB', 'EU', 'UN'], true)) {
                $countries[$code] = \Locale::getDisplayRegion('en_'.$code, 'en') ?: $code;
            }
        }
        asort($countries);

        return $countries;
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_email' => ['required', 'email', 'max:160'],
            'company' => ['required', 'string', 'min:2', 'max:160'],
            'country_code' => ['required', 'string', Rule::in(array_keys($this->countries()))],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\\s-]+$/'],
            'part_number' => ['required', 'string', 'min:2', 'max:120', 'regex:/[A-Za-z0-9]/'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'target_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'urgency' => ['required', 'in:standard,urgent,production_stop'],
            'lifecycle_need' => ['required', 'in:eol,obsolete,hard_to_find,excess_recovery,cost_reduction'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ], [
            'contact_name.required' => 'Please enter your name.',
            'contact_email.required' => 'Please enter a work email address.',
            'company.required' => 'Please enter your company name.',
            'part_number.required' => 'Please enter the manufacturer part number.',
            'quantity.required' => 'Please enter the required quantity.',
        ]);

        $partNumber = strtoupper(trim($validated['part_number']));

        $part = Part::query()
            ->where('part_number', $partNumber)
            ->when(filled($validated['manufacturer'] ?? null), fn ($q) => $q->where('manufacturer', $validated['manufacturer']))
            ->first();

        $sourcingRequest = SourcingRequest::create([
            ...$validated,
            'part_number' => $partNumber,
            'part_id' => $part?->id,
            'user_id' => $request->user()?->id,
            'reference' => SourcingRequest::generateReference(),
            'status' => 'open',
        ]);

        // Keep ERP dispatch independent of the saved public RFQ.
        if (config('erp.enabled')) {
            rescue(function () use ($sourcingRequest) {
                DB::transaction(function () use ($sourcingRequest) {
                    $runId = DB::table('erp_rfq_sync_runs')->insertGetId([
                        'sourcing_request_id' => $sourcingRequest->id,
                        'status' => 'queued',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    Bus::dispatch(
                        (new SyncRfqToErp($sourcingRequest->id, $runId))->beforeCommit()
                    );
                });
            });
        }

        // Signed so that sequential references cannot be guessed or enumerated.
        // A mail outage must not lose a request that is already saved.
        rescue(fn () => Mail::to(config('chipaxia.rfq_email'))->send(new InquiryMail(
            "New RFQ {$sourcingRequest->reference}: {$sourcingRequest->part_number}",
            implode("\n", [
                "Reference: {$sourcingRequest->reference}",
                "Part: {$sourcingRequest->part_number} {$sourcingRequest->manufacturer}",
                "Quantity: {$sourcingRequest->quantity}",
                "Urgency: {$sourcingRequest->urgency}",
                "Contact: {$sourcingRequest->contact_name}, {$sourcingRequest->company}",
                "Email: {$sourcingRequest->contact_email}",
                "Country: {$sourcingRequest->country_code}",
                "Phone: {$sourcingRequest->contact_phone}",
                '',
                (string) $sourcingRequest->notes,
            ]),
            $sourcingRequest->contact_email,
        )));

        $confirmationUrl = URL::temporarySignedRoute(
            'rfq.confirmation',
            now()->addDay(),
            ['reference' => $sourcingRequest->reference],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sourcing request {$sourcingRequest->reference} submitted."]);

        return redirect()->to($confirmationUrl);
    }

    public function confirmation(string $reference): Response
    {
        $sourcingRequest = SourcingRequest::where('reference', $reference)->firstOrFail();

        $part = $sourcingRequest->part;
        $replacements = $part
            ? $part->originalReplacements()->with(['originalPart', 'replacementPart.activeStockOffers'])->get()
                ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))->all()
            : [];

        return Inertia::render('Rfq/Confirmation', [
            // Only what the page displays: no contact details, notes or quotes.
            'request' => Arr::only(ChipaxiaPresenter::sourcingRequest($sourcingRequest), [
                'reference', 'company', 'part_number', 'manufacturer',
                'quantity', 'target_price', 'needed_by', 'status',
            ]),
            'replacements' => $replacements,
        ]);
    }

    public function index(Request $request): Response
    {
        $requests = SourcingRequest::query()
            ->where(function ($q) use ($request) {
                $q->where('user_id', $request->user()->id)
                    ->orWhere('contact_email', $request->user()->email);
            })
            ->with('quotes')
            ->latest('id')
            ->get()
            ->map(fn (SourcingRequest $r) => ChipaxiaPresenter::sourcingRequest($r))
            ->all();

        return Inertia::render('Requests/Index', [
            'requests' => $requests,
        ]);
    }

    public function show(Request $request, SourcingRequest $sourcingRequest): Response
    {
        abort_unless(
            $sourcingRequest->user_id === $request->user()->id || $sourcingRequest->contact_email === $request->user()->email,
            403
        );

        $sourcingRequest->load('quotes');

        $part = $sourcingRequest->part;
        $replacements = $part
            ? $part->originalReplacements()->with(['originalPart', 'replacementPart.activeStockOffers'])->get()
                ->map(fn (Replacement $r) => ChipaxiaPresenter::replacement($r))->all()
            : [];

        $matchingLots = $part
            ? $part->activeStockOffers()->with('part')->get()
                ->map(fn ($offer) => ChipaxiaPresenter::offer($offer))->all()
            : [];

        return Inertia::render('Requests/Show', [
            'request' => ChipaxiaPresenter::sourcingRequest($sourcingRequest),
            'replacements' => $replacements,
            'matching_lots' => $matchingLots,
        ]);
    }
}
