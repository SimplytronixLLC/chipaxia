<?php

namespace App\Services\Medhoryn;

use App\Models\Part;

final class HistoricalCatalogueMatcher
{
    /** @return array{status: string, part_id: int|null} */
    public function match(string $partNumber, ?string $manufacturer): array
    {
        $partNumber = trim($partNumber);
        if ($partNumber === '') {
            return ['status' => 'unmatched', 'part_id' => null];
        }
        $query = Part::query()->where('part_number', $partNumber);
        if ($manufacturer !== null && trim($manufacturer) !== '') {
            $query->where('manufacturer', trim($manufacturer));
        }
        $matches = $query->limit(2)->get(['id']);
        if ($matches->count() !== 1) {
            return ['status' => $matches->isEmpty() ? 'unmatched' : 'ambiguous', 'part_id' => null];
        }

        return ['status' => 'candidate_review', 'part_id' => (int) $matches->firstOrFail()->id];
    }
}
