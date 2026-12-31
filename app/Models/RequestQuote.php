<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestQuote extends Model
{
    protected $fillable = [
        'sourcing_request_id',
        'stock_offer_id',
        'supplier_code',
        'source_type',
        'quantity_available',
        'unit_price',
        'lead_time_days',
        'date_code',
        'is_verified',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
            'is_verified' => 'boolean',
        ];
    }

    /** @return BelongsTo<SourcingRequest, $this> */
    public function sourcingRequest(): BelongsTo
    {
        return $this->belongsTo(SourcingRequest::class);
    }

    /** @return BelongsTo<StockOffer, $this> */
    public function stockOffer(): BelongsTo
    {
        return $this->belongsTo(StockOffer::class);
    }
}
