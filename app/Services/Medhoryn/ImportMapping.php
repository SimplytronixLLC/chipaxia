<?php

namespace App\Services\Medhoryn;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ImportMapping
{
    /**
     * @param  array<string, mixed>  $mapping
     * @return array<string, int>
     */
    public function validate(array $mapping, int $columns): array
    {
        $allowed = ['email', 'name', 'company', 'part_number', 'manufacturer', 'quantity', 'requirement_date', 'target_price_usd', 'quoted_price_usd', 'currency', 'historical_status', 'remarks', 'source_reference'];
        $rules = ['email' => ['required', 'integer', 'min:0', 'max:'.($columns - 1)]];
        foreach (array_diff($allowed, ['email']) as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.($columns - 1)];
        }
        if (array_diff(array_keys($mapping), $allowed)) {
            throw ValidationException::withMessages(['mapping' => 'Unknown mapping field.']);
        }
        $validated = array_filter(Validator::make($mapping, $rules)->validate(), static fn ($value) => $value !== null);
        if (count(array_unique($validated)) !== count($validated)) {
            throw ValidationException::withMessages(['mapping' => 'Each column may be mapped only once.']);
        }

        return array_map('intval', $validated);
    }
}
