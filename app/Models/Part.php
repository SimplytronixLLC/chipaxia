<?php

namespace App\Models;

use App\Services\AlternateDiscoveryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $part_number
 * @property string $manufacturer
 * @property string $category
 * @property string $description
 * @property string|null $package_type
 * @property string $lifecycle_status
 * @property Carbon|null $eol_date
 * @property bool $rohs_compliant
 * @property int|null $lead_time_weeks
 * @property float|null $typical_price
 * @property array<string, mixed>|null $specifications
 * @property bool $featured
 */
class Part extends Model
{
    protected $fillable = [
        'part_number',
        'manufacturer',
        'category',
        'description',
        'package_type',
        'lifecycle_status',
        'eol_date',
        'rohs_compliant',
        'lead_time_weeks',
        'typical_price',
        'datasheet_url',
        'image_url',
        'sourcing_note',
        'specifications',
        'rohs_status',
        'featured',
    ];

    protected static function booted(): void
    {
        // An admin ticking or unticking RoHS is a real statement about the part.
        static::saving(function (Part $part) {
            if (config('ic_discovery.use_package_index', false) && (! $part->exists || $part->isDirty('specifications') || ! $part->discovery_package_key)) {
                $part->discovery_package_key = app(AlternateDiscoveryService::class)->packageKey($part->specifications ?? []);
            }
            if ($part->isDirty('rohs_compliant') && ! $part->isDirty('rohs_status')) {
                $part->rohs_status = $part->rohs_compliant ? 'compliant' : 'non_compliant';
            }
        });
    }

    protected function casts(): array
    {
        return [
            'eol_date' => 'date',
            'rohs_compliant' => 'boolean',
            'typical_price' => 'decimal:4',
            'featured' => 'boolean',
            'specifications' => 'array',
        ];
    }

    /** @return HasMany<StockOffer, $this> */
    public function stockOffers(): HasMany
    {
        return $this->hasMany(StockOffer::class);
    }

    /** @return HasMany<StockOffer, $this> */
    public function activeStockOffers(): HasMany
    {
        return $this->hasMany(StockOffer::class)->where('is_active', true)->orderBy('unit_price');
    }

    /** @return HasMany<Replacement, $this> */
    public function originalReplacements(): HasMany
    {
        return $this->hasMany(Replacement::class, 'original_part_id');
    }

    /** @return HasMany<Replacement, $this> */
    public function replacementFor(): HasMany
    {
        return $this->hasMany(Replacement::class, 'replacement_part_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_parts')->withTimestamps();
    }

    /**
     * @param  Builder<Part>  $query
     * @return Builder<Part>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! filled($term)) {
            return $query;
        }

        $term = trim($term);

        return $query->where(function ($q) use ($term) {
            $q->where('part_number', 'like', "%{$term}%")
                ->orWhere('manufacturer', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%")
                ->orWhere('category', 'like', "%{$term}%");
        });
    }
}
