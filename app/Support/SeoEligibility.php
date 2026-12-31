<?php

namespace App\Support;

use App\Models\Part;
use Illuminate\Database\Eloquent\Builder;

class SeoEligibility
{
    /** @return Builder<Part> */
    public static function query(): Builder
    {
        return Part::query()
            ->whereRaw("TRIM(COALESCE(part_number, '')) <> ''")
            ->whereRaw("TRIM(COALESCE(manufacturer, '')) <> ''")
            ->whereRaw("LENGTH(TRIM(COALESCE(description, ''))) >= 30")
            ->whereRaw("LOWER(TRIM(manufacturer)) NOT IN ('unknown', 'n/a', 'na', 'not specified', 'generic')")
            ->whereRaw("LOWER(TRIM(description)) NOT IN ('description not available', 'product description not available', 'no description available', 'technical information not available')")
            ->whereRaw('LOWER(TRIM(description)) <> LOWER(TRIM(part_number))');
    }

    public static function allows(Part $part): bool
    {
        return self::query()->whereKey($part->getKey())->exists();
    }
}
