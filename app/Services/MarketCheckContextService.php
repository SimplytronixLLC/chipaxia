<?php

namespace App\Services;

use App\Models\Replacement;
use App\Models\SourcingLog;
use Illuminate\Support\Collection;

class MarketCheckContextService
{
    /**
     * @param  Collection<int, int|string>  $partIds
     * @return array{
     *     recentLogsByPart: array<int, array<int, SourcingLog>>,
     *     alternatesByPart: array<int, array<int, array<string, mixed>>>
     * }
     */
    public function forPartIds(Collection $partIds): array
    {
        $ids = $partIds
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [
                'recentLogsByPart' => [],
                'alternatesByPart' => [],
            ];
        }

        $recentLogsByPart = SourcingLog::query()
            ->whereIn('part_id', $ids)
            ->latest('id')
            ->get([
                'id',
                'part_id',
                'vendor_name',
                'channel',
                'status',
                'quoted_qty',
                'unit_price',
                'lead_time_days',
                'notes',
                'created_at',
            ])
            ->groupBy('part_id')
            ->map(fn (Collection $rows) => $rows->take(5)->values()->all())
            ->all();

        $alternatesByPart = Replacement::query()
            ->with('replacementPart:id,part_number,manufacturer')
            ->whereIn('original_part_id', $ids)
            ->get()
            ->groupBy('original_part_id')
            ->map(fn (Collection $rows) => $rows->map(fn (Replacement $r) => [
                'id' => $r->replacementPart->id ?? $r->replacement_part_id,
                'part_number' => $r->replacementPart->part_number ?? '',
                'manufacturer' => $r->replacementPart?->manufacturer,
                'compatibility' => $r->compatibility ?? null,
                'confidence' => $r->confidence ?? null,
            ])->values()->all())
            ->all();

        return [
            'recentLogsByPart' => $recentLogsByPart,
            'alternatesByPart' => $alternatesByPart,
        ];
    }
}
