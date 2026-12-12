<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorEarning;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;

/**
 * Vendor commission engine (§17 کیف پول و دفترکل, §14 rule 14).
 *
 * Records the credit side of the vendor sub-ledger when an order is
 * delivered. All money math goes through {@see MoneyMath} (float ممنوب).
 * Settlement / withdrawal side lives in {@see VendorWalletService}.
 */
class VendorCommissionService
{
    /**
     * Get the current commission percentage (0–100) from settings,
     * as an exact decimal string (BCMath-safe, §14 rule 14).
     */
    public function commissionPercent(): string
    {
        $value = MoneyMath::normalize(Setting::get('vendor_commission_percent', 10));

        if (MoneyMath::compare($value, '0') < 0) {
            return '0.00';
        }

        if (MoneyMath::compare($value, '100') > 0) {
            return '100.00';
        }

        return $value;
    }

    /**
     * Calculate and record vendor earnings for a single delivered order.
     *
     * Idempotent: does nothing if earnings already exist for the order
     * (order → seller → product triple is the natural unique key).
     *
     * @return int Number of earning rows created.
     */
    public function processOrder(Order $order): int
    {
        if (! $order->isDelivered() || ! $order->isPaid()) {
            return 0;
        }

        // Already processed? (duplicate dispatch / status re-save)
        if (VendorEarning::where('order_id', $order->id)->exists()) {
            return 0;
        }

        $percent = $this->commissionPercent();
        $ruleVersion = (string) Setting::get('financial_rule_version', '1.0.0');
        $currency = (string) Setting::get('currency', 'IRR');

        return DB::transaction(function () use ($order, $percent, $ruleVersion, $currency) {
            $count = 0;

            foreach ($order->items()->with('product.seller')->get() as $item) {
                $product = $item->product;

                // Only process products that have a seller.
                if (! $product || ! $product->seller_id || ! $product->seller) {
                    continue;
                }

                $saleAmount = MoneyMath::normalize($item->total_price);

                if (MoneyMath::compare($saleAmount, '0') <= 0) {
                    continue;
                }

                // commission = sale × % / 100 (exact, bcmath).
                $commission = MoneyMath::percent($saleAmount, $percent);
                $vendorShare = MoneyMath::sub($saleAmount, $commission);

                // Idempotency guard at the row level as well: one earning row
                // per (order, product) even if the order has duplicate items.
                $existing = VendorEarning::where('order_id', $order->id)
                    ->where('product_id', $product->id)
                    ->first();
                if ($existing) {
                    continue;
                }

                VendorEarning::create([
                    'user_id' => $product->seller_id,
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'sale_amount' => $saleAmount,
                    'commission' => $commission,
                    'vendor_share' => $vendorShare,
                    'status' => 'pending',
                    'settled_amount' => '0',
                    'rule_version' => $ruleVersion,
                    'currency' => $currency,
                ]);

                $count++;
            }

            return $count;
        });
    }

    /**
     * Total pending (unsettled) earnings for a vendor, exact decimal string.
     *
     * Accounts for partial settlement: a pending row contributes
     * `vendor_share - settled_amount`, never negative.
     */
    public function pendingEarnings(User $vendor): string
    {
        $total = '0';

        foreach (
            VendorEarning::where('user_id', $vendor->id)
                ->where('status', 'pending')
                ->get(['vendor_share', 'settled_amount']) as $earning
        ) {
            $unsettled = MoneyMath::sub(
                MoneyMath::normalize($earning->vendor_share),
                MoneyMath::normalize($earning->settled_amount)
            );

            $total = MoneyMath::add($total, MoneyMath::compare($unsettled, '0') < 0 ? '0' : $unsettled);
        }

        return $total;
    }

    /**
     * Total lifetime earnings for a vendor, exact decimal string.
     */
    public function totalEarnings(User $vendor): string
    {
        $total = '0';

        foreach (
            VendorEarning::where('user_id', $vendor->id)->get(['vendor_share']) as $earning
        ) {
            $total = MoneyMath::add($total, MoneyMath::normalize($earning->vendor_share));
        }

        return $total;
    }

    /**
     * Settle all pending earnings for a vendor.
     *
     * Delegates to the wallet service so the per-row `settled_amount`
     * accounting stays consistent (kept for backward compatibility).
     *
     * @return int Number of rows touched.
     */
    public function settle(User $vendor): int
    {
        return app(VendorWalletService::class)->settleExact($vendor, $this->pendingEarnings($vendor));
    }
}
