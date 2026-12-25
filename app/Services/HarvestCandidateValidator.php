<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartCandidate;

class HarvestCandidateValidator
{
    public function inspect(PartCandidate $candidate): array
    {
        $reasons = [];
        $specs = [];
        $raw = json_decode($candidate->raw_data, true);
        $raw = is_array($raw) ? $raw : [];
        $maker = PartHarvester::makerKey($candidate->manufacturer);
        if ($candidate->status !== 'pending' || $candidate->source !== 'mouser') $reasons[] = 'Not a pending Mouser candidate';
        if (!config('harvest.mouser_show_on_site') || !config('harvest.digikey.show_on_site')) $reasons[] = 'Publication permissions required';
        if ($maker === '' || trim($candidate->part_number) === '') $reasons[] = 'Missing identity';
        if (strcasecmp(trim((string) ($raw['ManufacturerPartNumber'] ?? '')), $candidate->part_number) !== 0
            || PartHarvester::makerKey((string) ($raw['Manufacturer'] ?? '')) !== $maker) $reasons[] = 'Harvest identity mismatch';
        if (trim((string) $candidate->category) === '' || trim((string) $candidate->description) === '') $reasons[] = 'Missing catalog metadata';
        if (Part::whereRaw('LOWER(part_number) = ?', [strtolower($candidate->part_number)])->exists()) $reasons[] = 'Existing or ambiguous catalog MPN';
        if (PartCandidate::whereRaw('LOWER(part_number) = ?', [strtolower($candidate->part_number)])->where('id', '!=', $candidate->id)->exists()) $reasons[] = 'Duplicate or ambiguous candidate MPN';
        $ca = $raw['DigiKey'] ?? [];
        if (empty($ca['fetched_at'])) $reasons[] = 'Missing CA lookup provenance';
        foreach (($ca['specs'] ?? []) as $name => $value) {
            if (!is_scalar($value)) continue;
            $name = trim((string) $name);
            $value = trim((string) $value);
            if ($name === '' || in_array(strtolower($value), ['', '-', 'unknown', 'n/a', 'not verified'], true)) continue;
            if (preg_match('/packaging|pack qty|pack quantity|price|stock|availability|lead.time|minimum.order|moq|digi.?key|mouser|product status|programmable/i', $name)) continue;
            $specs[$name] = $value;
        }
        if (count($specs) < 3) $reasons[] = 'Fewer than three usable CA specification fields';
        $normalize = fn ($v) => strtolower(preg_replace('/\s+/', '', trim((string) $v)));
        foreach (($raw['ProductAttributes'] ?? []) as $attribute) {
            $name = trim((string) ($attribute['AttributeName'] ?? ''));
            $value = trim((string) ($attribute['AttributeValue'] ?? ''));
            if (isset($specs[$name]) && $value !== '' && $value !== '-' && $normalize($value) !== $normalize($specs[$name])) {
                $reasons[] = 'Conflicting listed specification: '.$name;
            }
        }
        return ['eligible' => $reasons === [], 'reasons' => array_unique($reasons), 'specs' => $specs];
    }
}
