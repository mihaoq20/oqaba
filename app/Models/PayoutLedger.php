<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\MoneyMath;
use RuntimeException;

class PayoutLedger extends Model
{
    use HasFactory;

    protected $table = 'payout_ledger';

    protected $fillable = [
        'user_id',
        'order_id',
        'reward_type',
        'amount',
        'status',
        'description',
        'processed_at',
        'idempotency_key',
        'source',
        'rule_version',
        'currency',
        'reversal_of',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'processed_at' => 'datetime',
    ];

    /**
     * The ledger is append-only (master prompt §14 rule 11, §17):
     * entries can never be altered or removed — corrections are made
     * exclusively through independent reversal events.
     */
    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            throw new RuntimeException(
                'PayoutLedger is append-only (دفترکل append-only است); corrections must use a reversal entry.'
            );
        });

        static::deleting(function (self $entry): void {
            throw new RuntimeException(
                'PayoutLedger is append-only; ledger entries cannot be deleted.'
            );
        });
    }

    /**
     * The user who received the payout.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The order that triggered the payout, if any.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The original entry this row reverses (reversal events only).
     */
    public function reversalSource(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of');
    }

    /**
     * Reversal entries that reference this one.
     */
    public function reversals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'reversal_of');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Whether this row is a reversal (negative, linked to an original entry).
     */
    public function isReversal(): bool
    {
        return $this->reversal_of !== null && MoneyMath::compare((string) $this->amount, '0') < 0;
    }
}
