<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourcingLog extends Model
{
    protected $fillable = [
        'part_id',
        'sourcing_request_id',
        'vendor_name',
        'channel',
        'status',
        'quoted_qty',
        'unit_price',
        'lead_time_days',
        'notes',
        'checked_by',
    ];

    protected $casts = [
        'unit_price' => 'decimal:4',
    ];

    /** @return BelongsTo<Part, $this> */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    /** @return BelongsTo<SourcingRequest, $this> */
    public function sourcingRequest(): BelongsTo
    {
        return $this->belongsTo(SourcingRequest::class);
    }
}
