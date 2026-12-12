<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\OrderRefundService;
use App\Services\RewardEngineService;

class OrderObserver
{
    public function __construct(
        protected RewardEngineService $rewards,
        protected OrderRefundService $refunds,
    ) {}

    /**
     * payment_status transitions:
     *  - → paid      : process rewards (binary tree, sponsor, depth, ...).
     *  - paid → cancelled: the order is refunded in full through the
     *                      append-only reversal flow (§14 rule 12).
     *  - paid → refunded : handled exclusively by OrderRefundService.
     */
    public function updated(Order $order): void
    {
        if (! $order->wasChanged('payment_status')) {
            return;
        }

        if ($order->payment_status === 'paid') {
            $this->rewards->processOrder($order);
        } elseif ($order->payment_status === 'cancelled'
            && $order->getOriginal('payment_status') === 'paid') {
            $this->refunds->refund($order->fresh());
        }
    }
}
