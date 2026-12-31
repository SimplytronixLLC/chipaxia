<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property \Carbon\CarbonInterface|null $verified_at */
class Replacement extends Model
{
    protected $fillable = [
        'original_part_id',
        'replacement_part_id',
        'compatibility',
        'confidence',
        'summary',
        'technical_notes',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Part, $this> */
    public function originalPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'original_part_id');
    }

    /** @return BelongsTo<Part, $this> */
    public function replacementPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'replacement_part_id');
    }
}
