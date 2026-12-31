<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartEnrichment extends Model
{
    protected $fillable = [
        'mpn',
        'manufacturer',
        'slug',
        'status',
        'source_type',
        'datasheet_url',
        'lifecycle_status',
        'pcn_eol_notes',
        'engineering_summary',
        'pin_to_pin_replacements',
        'key_specs',
        'search_hits',
        'has_oem_excess',
        'is_indexable',
        'enriched_at',
        'last_requested_at',
    ];

    protected function casts(): array
    {
        return [
            'pin_to_pin_replacements' => 'array',
            'key_specs' => 'array',
            'has_oem_excess' => 'boolean',
            'is_indexable' => 'boolean',
            'enriched_at' => 'datetime',
            'last_requested_at' => 'datetime',
        ];
    }

    /**
     * Decide whether this part page earns Google indexation.
     * Raw, unenriched API pages stay noindex until they have unique value.
     */
    public function qualifiesForIndexing(): bool
    {
        if ($this->has_oem_excess) {
            return true;
        }

        if ($this->status !== 'enriched') {
            return false;
        }

        $hasSummary = filled($this->engineering_summary);
        $hasReplacements = ! empty($this->pin_to_pin_replacements);
        $hasSpecs = ! empty($this->key_specs);

        return $hasSummary || $hasReplacements || $hasSpecs;
    }

    public function robotsMeta(): string
    {
        return ($this->is_indexable || $this->qualifiesForIndexing())
            ? 'index,follow'
            : 'noindex,follow';
    }
}
