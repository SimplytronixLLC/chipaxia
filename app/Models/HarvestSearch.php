<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HarvestSearch extends Model
{
    protected $attributes = ['is_active' => true, 'next_page' => 1, 'last_failed' => false, 'queued_total' => 0];

    protected $fillable = ['keyword', 'manufacturer', 'category', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_run_at' => 'datetime'];
    }

    public function label(): string
    {
        return implode(' · ', array_filter([$this->keyword, $this->manufacturer, $this->category]));
    }
}
