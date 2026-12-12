<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorEarning;
use Illuminate\Support\Facades\DB;

class VendorCommissionService
{
    /**
     * Get the current commission percentage (0–100) from settings.
     */
    public function commissionPercent(): float
    {
        $value = (float) Setting::get('vendor_commission_percent', 10);
        return min(max($value, 0), 100);
    }

    /**
     * Calculate and record vendor earnings for a single delivered order.
     *
     * Idempotent: does nothing if earnings already exist for the order.
     *
     * @return int Number of earning rows created.
     */
    public function processOrder(Order $order): int
    {
        // Already processed?
        if (VendorEarning::where('order_id', $order->id)->exists()) {
            return 0;
        }

        if (! $order->isDelivered() || ! $order->isPaid()) {
            return 0;
        }

        $percent = $this->commissionPercent();

        return DB::transaction(function () use ($order, $percent) {
            $count = 0;

            foreach ($order->items()->with('product.seller')->get() as $item) {
                $product = $item->product;

                // Only process products that have a seller.
                if (! $product || ! $product->seller_id) {
                    continue;
                }

                $seller = $product->seller;

                if (! $seller) {
                    continue;
                }

                $saleAmount = (float) $item->total_price;
                $commission = round($saleAmount * $percent / 100, 2);
                $vendorShare = round($saleAmount - $commission, 2);

                VendorEarning::create([
                    'user_id' => $seller->id,
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'sale_amount' => $saleAmount,
                    'commission' => $commission,
                    'vendor_share' => $vendorShare,
                    'status' => 'pending',
                ]);

                $count++;
            }

            return $count;
        });
    }

    /**
     * Total pending (unsettled) earnings for a vendor.
     */
    public function pendingEarnings(User $vendor): float
    {
        return (float) VendorEarning::where('user_id', $vendor->id)
            ->where('status', 'pending')
            ->sum('vendor_share');
    }

    /**
     * Total lifetime earnings for a vendor.
     */
    public function totalEarnings(User $vendor): float
    {
        return (float) VendorEarning::where('user_id', $vendor->id)
            ->sum('vendor_share');
    }

    /**
     * Settle all pending earnings for a vendor (mark as settled).
     *
     * @return int Number of rows settled.
     */
    public function settle(User $vendor): int
    {
        return VendorEarning::where('user_id', $vendor->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'settled',
                'settled_at' => now(),
            ]);
    }
}
