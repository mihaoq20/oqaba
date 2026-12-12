<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\RewardEngineService;

class OrderObserver
{
    public function __construct(
        protected RewardEngineService $rewards,
    ) {}

    /**
     * When an order's payment status transitions to "paid", process rewards.
     */
    public function updated(Order $order): void
    {
        if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
            $this->rewards->processOrder($order);
        }
    }
}
