<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reward extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'order_id', 'amount', 'type', 'status', 'description'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * Get the user who received this reward.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the order associated with this reward (nullable).
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Check if reward is pending.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if reward is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }
}
