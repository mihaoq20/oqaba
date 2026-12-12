<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'store_name', 'logo', 'is_approved', 'approved_at', 'rejection_reason',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
        'approved_at' => 'datetime',
    ];

    /**
     * The owner of this vendor profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Earnings recorded for this vendor.
     */
    public function earnings(): HasMany
    {
        return $this->hasMany(VendorEarning::class, 'user_id');
    }

    /**
     * Withdrawal requests made by this vendor.
     */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class, 'user_id');
    }

    /**
     * Whether the vendor is approved to sell.
     */
    public function isApproved(): bool
    {
        return $this->is_approved;
    }
}
