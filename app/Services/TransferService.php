<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\WalletException;
use App\Models\AuditLog;
use App\Models\PayoutLedger;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;

/**
 * OI-7 — user-to-user balance transfer, ledger-backed (D12).
 *
 * `payout_ledger` is the source of truth; `users.balance` is a cache that mirrors
 * it. A transfer writes ONE negative debit (sender) and ONE positive credit
 * (receiver) to the ledger, then applies the same delta to both users' balances.
 * The ledger's unique `idempotency_key` makes a replay a no-op, and the
 * sender's available balance (which already excludes pending withdrawals) is the
 * ceiling, so the sender can never go negative.
 */
class TransferService
{
    public function __construct(
        private readonly RateResolverService $rates,
    ) {}

    /**
     * Move `amount` of available balance from `$from` to `$to`.
     *
     * @throws InsufficientFundsException when the sender lacks available balance.
     * @throws WalletException            for self-transfer / missing recipient.
     */
    public function transfer(User $from, User $to, string $amount, string $reference = ''): PayoutLedger
    {
        $amount = MoneyMath::normalize($amount);

        if ((int) $from->id === (int) $to->id) {
            throw new WalletException('You cannot transfer to yourself.');
        }

        return DB::transaction(function () use ($from, $to, $amount, $reference) {
            $fromId = (int) $from->id;
            $toId = (int) $to->id;
            $minId = min($fromId, $toId);
            $maxId = max($fromId, $toId);

            // Lock both rows in a consistent (id-ordered) sequence to serialize
            // concurrent debits of the same accounts and avoid deadlocks.
            $locked = User::whereKey([$minId, $maxId])->orderBy('id')->lockForUpdate()->get();
            $sender = $locked->firstWhere('id', $fromId);
            $receiver = $locked->firstWhere('id', $toId);

            if (! $sender || ! $receiver) {
                throw new WalletException('Recipient not found.');
            }

            // Idempotency: both ledger legs (debit + credit) share ONE derived
            // key — `transfer:{from}:{to}:{amount_2dp}:{reference}` — so a replay
            // of the same logical transfer is a guaranteed no-op. The composite
            // unique on (idempotency_key, reward_type) enforces this at the DB
            // level; the check below enforces it at the application layer.
            $key = sprintf('transfer:%d:%d:%s:%s', $fromId, $toId, $amount, $reference);
            $existing = PayoutLedger::where('idempotency_key', $key)->first();
            if ($existing) {
                // OI-11 (Phase 11): a replay is a no-op on the ledger, but the
                // attempt itself is a security-relevant event — record it.
                AuditLog::log(
                    action: 'transfer.replayed',
                    user: $from,
                    subject: $existing,
                    newValues: [
                        'amount' => $amount,
                        'recipient_id' => $toId,
                        'reference' => $reference,
                    ],
                );

                return $existing;
            }

            // Negative-balance guard (D12): the sender's current balance is the
            // ceiling, so the sender can never go negative.
            $available = (string) $sender->balance;
            if (MoneyMath::compare($amount, $available) > 0) {
                throw new InsufficientFundsException(
                    "Insufficient available balance: need {$amount}, have {$available}."
                );
            }

            $ruleVersion = $this->rates->activeVersionString();
            $now = now();

            $debit = PayoutLedger::create([
                'user_id' => $fromId,
                'reward_type' => 'transfer_out',
                'amount' => MoneyMath::negate($amount),
                'status' => 'completed',
                'description' => "Transfer of {$amount} to user #{$toId}",
                'processed_at' => $now,
                'idempotency_key' => $key,
                'source' => 'transfer',
                'rule_version' => $ruleVersion,
            ]);

            PayoutLedger::create([
                'user_id' => $toId,
                'reward_type' => 'transfer_in',
                'amount' => $amount,
                'status' => 'completed',
                'description' => "Transfer of {$amount} from user #{$fromId}",
                'processed_at' => $now,
                'idempotency_key' => $key,
                'source' => 'transfer',
                'rule_version' => $ruleVersion,
            ]);

            $sender->forceFill(['balance' => MoneyMath::sub((string) $sender->balance, $amount)])->save();
            $receiver->forceFill(['balance' => MoneyMath::add((string) $receiver->balance, $amount)])->save();

            // OI-11 (Phase 11): audit inside the transaction so the entry rolls
            // back with the transfer if anything later fails.
            AuditLog::log(
                action: 'transfer.completed',
                user: $from,
                subject: $debit,
                newValues: [
                    'amount' => $amount,
                    'recipient_id' => $toId,
                    'reference' => $reference,
                ],
            );

            return $debit;
        });
    }
}