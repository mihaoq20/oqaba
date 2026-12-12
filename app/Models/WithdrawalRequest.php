<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WithdrawalRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'amount', 'payment_method', 'account_info',
        'status', 'admin_note', 'processed_at',
        'idempotency_key', 'rule_version', 'currency',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'processed_at' => 'datetime',
    ];

    /**
     * The vendor requesting the withdrawal.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the request is still awaiting admin action.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
