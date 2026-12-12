<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PayoutLedger;
use App\Models\Setting;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Refund / chargeback flow (master prompt §14 rules 8 & 12, §23 scenarios 3–6):
 * corrections are append-only reversal events (never edits), full and partial
 * refunds produce exact, auditable effects, and repeats are guaranteed no-ops
 * via unique idempotency keys.
 */
class OrderRefundService
{
    /**
     * Refund an order (full, or partial when $refundAmount is given).
     *
     * @param  string|float|int|null  $refundAmount  Amount to refund; null = full remaining amount.
     * @return array{refunded: string, cumulative: string, reversals: int, status: string}
     */
    public function refund(Order $order, string|float|int|null $refundAmount = null): array
    {
        $final = MoneyMath::normalize($order->final_amount);
        $refunded = MoneyMath::normalize($order->refunded_amount);

        // Replay on an already-fully-refunded order is a guaranteed no-op (§14 rule 8).
        if (MoneyMath::compare($refunded, $final) >= 0) {
            return ['refunded' => '0.00', 'cumulative' => $refunded, 'reversals' => 0, 'status' => $order->payment_status];
        }

        if (! in_array($order->payment_status, ['paid', 'partially_refunded'], true)) {
            throw new RuntimeException('سفارش در وضعیت پرداخت‌شده نیست؛ بازپرداخت ممکن نیست.');
        }

        // Requested amount (null => everything that remains refundable).
        $requested = $refundAmount === null
            ? MoneyMath::sub($final, $refunded)
            : MoneyMath::normalize($refundAmount);

        if (MoneyMath::compare($requested, '0') <= 0) {
            return ['refunded' => '0.00', 'cumulative' => $refunded, 'reversals' => 0, 'status' => $order->payment_status];
        }

        // Never allow refunding more than the paid amount (exact decimal check).
        if (MoneyMath::compare(MoneyMath::add($refunded, $requested), $final) > 0) {
            $requested = MoneyMath::sub($final, $refunded);
        }

        return DB::transaction(fn () => $this->applyRefund($order, $requested, $final, $refunded));
    }

    /**
     * Compute and persist the reversal lines for one refund step (in tx).
     *
     * @return array{refunded: string, cumulative: string, reversals: int, status: string}
     */
    protected function applyRefund(Order $order, string $requested, string $final, string $refunded): array
    {
        $newCumulative = MoneyMath::add($refunded, $requested);

        // Idempotency: same cumulative refund => same key prefix => no double reversal.
        $idempotencyKey = 'refund:' . $order->id . ':' . $newCumulative;
        if (PayoutLedger::where('idempotency_key', 'like', $idempotencyKey . '%')->exists()) {
            return [
                'refunded' => '0.00',
                'cumulative' => $refunded,
                'reversals' => 0,
                'status' => $order->fresh()->payment_status,
            ];
        }

        $ratio = MoneyMath::div($requested, $final, 6);

        $payouts = PayoutLedger::where('order_id', $order->id)
            ->where('amount', '>', 0)
            ->whereNull('reversal_of')
            ->orderBy('id')
            ->get();

        // Amount already reversed per original entry (guards repeated partial refunds).
        $reversedBySource = PayoutLedger::whereNotNull('reversal_of')
            ->whereIn('reversal_of', $payouts->pluck('id'))
            ->get()
            ->groupBy('reversal_of')
            ->map(fn ($g) => MoneyMath::normalize($g->sum('amount'))); // negative sums

        $lines = [];
        foreach ($payouts as $payout) {
            // Remaining refundable = credited + already-reversed (a negative sum).
            $cap = MoneyMath::add((string) $payout->amount, $reversedBySource[$payout->id] ?? '0');
            if (MoneyMath::compare($cap, '0') <= 0) {
                continue;
            }
            $lines[] = ['payout' => $payout, 'amount' => MoneyMath::mul((string) $payout->amount, $ratio), 'cap' => $cap];
        }

        // Exact accounting: absorb the pro-rata remainder into the largest line.
        if ($lines !== []) {
            $sum = '0';
            foreach ($lines as $line) {
                $sum = MoneyMath::add($sum, $line['amount']);
            }
            $diff = MoneyMath::sub($requested, $sum);
            if (MoneyMath::compare($diff, '0') !== 0) {
                usort($lines, fn ($a, $b) => MoneyMath::compare($b['amount'], $a['amount']));
                $adjusted = MoneyMath::add($lines[0]['amount'], $diff);
                $lines[0]['amount'] = MoneyMath::compare($adjusted, $lines[0]['cap']) > 0
                    ? $lines[0]['cap']
                    : (MoneyMath::compare($adjusted, '0') > 0 ? $adjusted : '0');
            }
        }

        $currency = Setting::get('currency', 'IRR');
        $ruleVersion = Setting::get('financial_rule_version', '1.0.0');

        $reversals = 0;
        foreach ($lines as $line) {
            /** @var PayoutLedger $payout */
            $payout = $line['payout'];
            if (MoneyMath::compare($line['amount'], '0') <= 0) {
                continue;
            }

            PayoutLedger::create([
                'user_id' => $payout->user_id,
                'order_id' => $order->id,
                'reward_type' => $payout->reward_type,
                'amount' => MoneyMath::sub('0', $line['amount']),
                'status' => 'completed',
                'description' => "رویداد معکوس بازپرداخت سفارش #{$order->order_number} (عطف به ورودی #" . $payout->id . ')',
                'processed_at' => now(),
                'idempotency_key' => $idempotencyKey . ':rev:' . $payout->id,
                'source' => 'refund',
                'rule_version' => $ruleVersion,
                'currency' => $currency,
                'reversal_of' => $payout->id,
            ]);

            $user = User::whereKey($payout->user_id)->lockForUpdate()->first();
            if ($user) {
                $user->forceFill(['balance' => MoneyMath::sub((string) $user->balance, $line['amount'])])->save();
            }

            $reversals++;
        }

        $fullyRefunded = MoneyMath::compare($newCumulative, $final) >= 0;
        $status = $fullyRefunded ? 'refunded' : 'partially_refunded';

        $order->forceFill(['refunded_amount' => $newCumulative, 'payment_status' => $status])
            ->saveQuietly();

        return ['refunded' => $requested, 'cumulative' => $newCumulative, 'reversals' => $reversals, 'status' => $status];
    }
}