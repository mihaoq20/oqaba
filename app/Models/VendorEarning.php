<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorEarning extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'order_id', 'product_id', 'sale_amount',
        'commission', 'vendor_share', 'status', 'settled_at',
        'settled_amount', 'rule_version', 'currency',
    ];

    protected $casts = [
        'sale_amount' => 'decimal:2',
        'commission' => 'decimal:2',
        'vendor_share' => 'decimal:2',
        'settled_amount' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    /**
     * The vendor (user) who earned this amount.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The order this earning belongs to.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The product this earning is for.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Whether this earning is still pending settlement.
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
