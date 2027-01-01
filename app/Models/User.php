<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int<0, max> $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $company
 * @property string|null $job_title
 * @property string|null $phone
 * @property string $account_type
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'company', 'job_title', 'phone', 'account_type'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    public const ACCOUNT_TYPES = ['buyer', 'oem', 'stockist', 'distributor'];

    public const ACCOUNT_STATUSES = ['pending', 'approved', 'rejected'];

    /** account_status is deliberately not fillable: only an admin sets it. */
    protected $attributes = [
        'account_type' => 'buyer',
        'account_status' => 'pending',
    ];

    public function canUploadStock(): bool
    {
        return $this->account_status === 'approved'
            && in_array($this->account_type, ['stockist', 'distributor'], true);
    }

    /** @return HasMany<StockSubmission, $this> */
    public function stockSubmissions(): HasMany
    {
        return $this->hasMany(StockSubmission::class);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @return HasMany<SourcingRequest, $this> */
    public function sourcingRequests(): HasMany
    {
        return $this->hasMany(SourcingRequest::class);
    }

    /** @return BelongsToMany<Part, $this> */
    public function savedParts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class, 'saved_parts')->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
        ];
    }
}
