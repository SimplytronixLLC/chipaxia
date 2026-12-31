<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property \Illuminate\Support\Carbon|null $last_reply_at
 * @property \Illuminate\Support\Carbon|null $user_read_at
 * @property \Illuminate\Support\Carbon|null $admin_read_at
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class SupportTicket extends Model
{
    public const STATUSES = [
        'open',
        'in_progress',
        'awaiting_user',
        'resolved',
        'closed',
        'reopened',
    ];

    public const PRIORITIES = [
        'low',
        'normal',
        'high',
        'urgent',
    ];

    public const CATEGORIES = [
        'account',
        'technical',
        'rfq',
        'inventory',
        'quotation',
        'order',
        'shipping',
        'finance',
        'other',
    ];

    protected $fillable = [
        'subject',
        'category',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'last_reply_at' => 'datetime',
            'user_read_at' => 'datetime',
            'admin_read_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    /** @return HasMany<SupportMessage, $this> */
    public function publicMessages(): HasMany
    {
        return $this->messages()->where('is_internal', false);
    }

    /** @return HasMany<SupportTicketEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SupportTicketEvent::class);
    }
}
