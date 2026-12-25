<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartCandidate extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['source', 'manufacturer', 'part_number', 'category', 'description', 'raw_data'];
}
