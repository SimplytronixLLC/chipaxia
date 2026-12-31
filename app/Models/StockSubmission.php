<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockSubmission extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['part_number', 'manufacturer', 'quantity', 'unit_price', 'date_code'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
