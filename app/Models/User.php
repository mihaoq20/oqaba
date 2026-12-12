<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'phone', 'referral_code', 'referred_by', 'role_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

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
            'balance' => 'decimal:2',
        ];
    }

    /**
     * Get the role of the user.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Additional roles granted through the user_role pivot (multi-role, §10).
     * users.role_id remains the primary role; this relation holds extras.
     */
    public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }

    /**
     * The vendor profile of this user (if any).
     */
    public function vendorProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(VendorProfile::class);
    }

    /**
     * Withdrawal requests made by this user.
     */
    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    /**
     * Earnings recorded for this user (when acting as a vendor).
     */
    public function vendorEarnings(): HasMany
    {
        return $this->hasMany(VendorEarning::class);
    }

    /**
     * Get the cart of the user.
     */
    public function cart(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    /**
     * Get the orders of the user.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the rewards of the user.
     */
    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class);
    }

    /**
     * Get the referrals made by this user.
     */
    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    /**
     * Get the referrals received by this user.
     */
    public function referralsReceived(): HasMany
    {
        return $this->hasMany(Referral::class, 'referred_id');
    }

    /**
     * The user who referred this user (parent in the referral chain).
     */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by');
    }

    /**
     * Check if user has a specific role (primary role only).
     */
    public function hasRole(string $role): bool
    {
        return $this->role?->name === $role;
    }

    /**
     * Check if the user holds ANY of the given roles — the primary role_id
     * union the user_role pivot (master prompt §10 multi-role).
     *
     * @param  string|string[]  $roles
     */
    public function hasAnyRole(string|array $roles): bool
    {
        $roles = array_values(array_filter((array) $roles));
        if ($roles === []) {
            return true;
        }

        if ($this->role?->name !== null && in_array($this->role->name, $roles, true)) {
            return true;
        }

        if ($this->relationLoaded('roles')) {
            $pivotNames = $this->roles->pluck('name')->all();
        } else {
            $pivotRoleIds = \Illuminate\Support\Facades\DB::table('user_role')
                ->where('user_id', $this->getKey())
                ->pluck('role_id');
            $pivotNames = Role::whereIn('id', $pivotRoleIds)->pluck('name')->all();
        }

        return ! empty(array_intersect($pivotNames, $roles));
    }

    /**
     * Check if user is admin.
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Check if user is seller.
     */
    public function isSeller(): bool
    {
        return $this->hasRole('seller');
    }

    /**
     * Check if user is partner.
     */
    public function isPartner(): bool
    {
        return $this->hasRole('partner');
    }

    /**
     * Check if user is a leader (partner or seller) eligible for the
     * partner referral flow and leader-level rewards.
     */
    public function isLeader(): bool
    {
        return $this->isPartner() || $this->isSeller();
    }
}
