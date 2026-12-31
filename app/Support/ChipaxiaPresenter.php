<?php

namespace App\Support;

use App\Models\Part;
use App\Models\Replacement;
use App\Models\SourcingRequest;
use App\Models\StockOffer;

class ChipaxiaPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function part(Part $part, ?int $userId = null): array
    {
        $offers = $part->activeStockOffers->values();
        $verifiedOffers = $offers->where('is_verified', true);

        return [
            'id' => $part->id,
            'part_number' => $part->part_number,
            'manufacturer' => $part->manufacturer,
            'category' => $part->category,
            'description' => $part->description,
            'package_type' => $part->package_type,
            'lifecycle_status' => $part->lifecycle_status,
            'eol_date' => $part->eol_date?->toDateString(),
            'rohs_compliant' => match ($part->rohs_status) {
                'compliant' => true,
                'non_compliant' => false,
                default => null,
            },
            'lead_time_weeks' => $part->lead_time_weeks,
            'typical_price' => $part->typical_price,
            'datasheet_url' => $part->datasheet_url,
            'image_url' => $part->image_url,
            // Rows such as "DigiKey Programmable" describe that distributor's own service.
            'specifications' => array_filter(
                $part->specifications ?? [],
                fn ($name) => ! preg_match('/digi-?key/i', (string) $name),
                ARRAY_FILTER_USE_KEY,
            ),
            'specs_source' => $part->specs_source,
            'sourcing_note' => $part->sourcing_note,
            'featured' => $part->featured,
            'offer_count' => $offers->count(),
            'verified_offer_count' => $verifiedOffers->count(),
            'total_stock' => $offers->sum('quantity'),
            'best_price' => $offers->min('unit_price'),
            'replacement_count' => $part->originalReplacements->count(),
            'top_replacement' => $part->originalReplacements
                ->sortBy(fn (Replacement $r) => $r->confidence === 'verified' ? 0 : 1)
                ->first()
                ?->replacementPart?->part_number,
            'is_saved' => $userId !== null && $part->savedBy->contains('id', $userId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function offer(StockOffer $offer): array
    {
        return [
            'id' => $offer->id,
            'lot_code' => $offer->lot_code,
            'supplier_code' => $offer->supplier_code,
            'source_type' => $offer->source_type,
            'region' => $offer->region,
            'quantity' => $offer->quantity,
            'moq' => $offer->moq,
            'unit_price' => $offer->unit_price,
            'date_code' => $offer->date_code,
            'condition' => $offer->condition,
            'lead_time_days' => $offer->lead_time_days,
            'verification_level' => $offer->verification_level,
            'certifications' => $offer->certifications ?? [],
            'is_verified' => $offer->is_verified,
            'notes' => $offer->notes,
            'part' => $offer->relationLoaded('part') && $offer->part
                ? [
                    'id' => $offer->part->id,
                    'part_number' => $offer->part->part_number,
                    'manufacturer' => $offer->part->manufacturer,
                    'description' => $offer->part->description,
                    'package_type' => $offer->part->package_type,
                    'lifecycle_status' => $offer->part->lifecycle_status,
                ]
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function replacement(Replacement $replacement): array
    {
        return [
            'id' => $replacement->id,
            'compatibility' => $replacement->compatibility,
            'confidence' => $replacement->confidence,
            'summary' => $replacement->summary,
            'technical_notes' => $replacement->technical_notes,
            'verified_by' => $replacement->verified_by,
            'verified_at' => $replacement->verified_at?->toDateString(),
            'original_part' => $replacement->originalPart ? [
                'id' => $replacement->originalPart->id,
                'part_number' => $replacement->originalPart->part_number,
                'manufacturer' => $replacement->originalPart->manufacturer,
                'lifecycle_status' => $replacement->originalPart->lifecycle_status,
                'package_type' => $replacement->originalPart->package_type,
                'available_stock' => $replacement->originalPart->activeStockOffers->sum('quantity'),
            ] : null,
            'replacement_part' => $replacement->replacementPart ? [
                'id' => $replacement->replacementPart->id,
                'part_number' => $replacement->replacementPart->part_number,
                'manufacturer' => $replacement->replacementPart->manufacturer,
                'lifecycle_status' => $replacement->replacementPart->lifecycle_status,
                'package_type' => $replacement->replacementPart->package_type,
                'typical_price' => $replacement->replacementPart->typical_price,
                'available_stock' => $replacement->replacementPart->activeStockOffers->sum('quantity'),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function sourcingRequest(SourcingRequest $request): array
    {
        return [
            'id' => $request->id,
            'reference' => $request->reference,
            'contact_name' => $request->contact_name,
            'contact_email' => $request->contact_email,
            'company' => $request->company,
            'part_number' => $request->part_number,
            'manufacturer' => $request->manufacturer,
            'part_id' => $request->part_id,
            'quantity' => $request->quantity,
            'target_price' => $request->target_price,
            'needed_by' => $request->needed_by?->toDateString(),
            'urgency' => $request->urgency,
            'lifecycle_need' => $request->lifecycle_need,
            'notes' => $request->notes,
            'status' => $request->status,
            'created_at' => $request->created_at?->toDateString(),
            'quote_count' => $request->quotes->count(),
            'best_quote_price' => $request->quotes->min('unit_price'),
            'quotes' => $request->quotes->map(fn ($quote) => [
                'id' => $quote->id,
                'supplier_code' => $quote->supplier_code,
                'source_type' => $quote->source_type,
                'quantity_available' => $quote->quantity_available,
                'unit_price' => $quote->unit_price,
                'lead_time_days' => $quote->lead_time_days,
                'date_code' => $quote->date_code,
                'is_verified' => $quote->is_verified,
                'notes' => $quote->notes,
            ])->values()->all(),
        ];
    }
}
