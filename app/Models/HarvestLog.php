<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HarvestLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['trigger', 'label', 'page', 'found', 'queued', 'part_numbers', 'error'];

    protected function casts(): array
    {
        return ['part_numbers' => 'array'];
    }

    public static function callsToday(): int
    {
        return static::where('created_at', '>=', now()->startOfDay())->count();
    }
}
