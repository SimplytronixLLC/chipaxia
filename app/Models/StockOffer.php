<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOffer extends Model
{
    protected $fillable = [
        'part_id',
        'lot_code',
        'supplier_code',
        'source_type',
        'region',
        'quantity',
        'moq',
        'unit_price',
        'currency',
        'date_code',
        'condition',
        'lead_time_days',
        'verification_level',
        'certifications',
        'is_verified',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
            'certifications' => 'array',
            'is_verified' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }
}
