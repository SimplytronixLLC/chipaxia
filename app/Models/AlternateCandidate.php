<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $matched_specs
 * @property array<string, mixed>|null $different_specs
 * @property array<int, string>|null $unknown_specs
 */
class AlternateCandidate extends Model
{
    protected $fillable = [
        'original_part_id',
        'candidate_part_id',
        'score',
        'compatibility',
        'status',
        'matched_specs',
        'different_specs',
        'unknown_specs',
        'discovery_method',
        'discovered_at',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'matched_specs' => 'array',
            'different_specs' => 'array',
            'unknown_specs' => 'array',
            'discovered_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Part, $this> */
    public function originalPart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'original_part_id');
    }

    /** @return BelongsTo<Part, $this> */
    public function candidatePart(): BelongsTo
    {
        return $this->belongsTo(Part::class, 'candidate_part_id');
    }
}
