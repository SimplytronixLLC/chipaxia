<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property \Carbon\CarbonInterface|null $needed_by */
class SourcingRequest extends Model
{
    protected $fillable = [
        'reference',
        'user_id',
        'contact_name',
        'contact_email',
        'company',
        'country_code',
        'contact_phone',
        'part_number',
        'manufacturer',
        'part_id',
        'quantity',
        'target_price',
        'needed_by',
        'urgency',
        'lifecycle_need',
        'notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'target_price' => 'decimal:4',
            'needed_by' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Part, $this> */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    /** @return HasMany<RequestQuote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(RequestQuote::class)->orderBy('unit_price');
    }

    public static function generateReference(): string
    {
        $year = now()->year;
        $next = (int) static::where('reference', 'like', "CX-{$year}-%")->count() + 1;

        do {
            $reference = sprintf('CX-%d-%04d', $year, $next++);
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }
}
