<?php

namespace App\Jobs;

use App\Models\PayoutLedger;
use App\Models\Reward;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ProcessReward implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * How long (seconds) to hold the unique lock for this job.
     * 30s is generous enough for the credit to complete,
     * short enough to release quickly if the worker dies.
     */
    public int $uniqueFor = 30;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 60;

    /**
     * Get the backoff for the job in seconds.
     * Exponential backoff: 1s, 2s, 4s.
     */
    public function backoff(): array
    {
        return [1, 2, 4];
    }

    /**
     * Create a new job instance.
     *
     * @param  float|string  $amount  Exact decimal string preferred (§14 rule 14).
     * @param  string|null  $idempotencyKey  Unique key that makes the credit
     *                                        replay-safe (webhook replay / retry).
     */
    public function __construct(
        public int $userId,
        public ?int $orderId,
        public string $rewardType,
        public float|string $amount,
        public string $description,
        public ?string $idempotencyKey = null,
    ) {}

    /**
     * The stable idempotency key for this credit. When none is provided a
     * deterministic key is derived from the business fields, so a retried job
     * resolves to the same key.
     */
    public function idempotencyKey(): string
    {
        return $this->idempotencyKey
            ?? hash('sha256', implode('|', [
                'credit', $this->userId, $this->orderId, $this->rewardType,
                MoneyMath::normalize($this->amount), $this->description,
            ]));
    }

    /**
     * ShouldBeUnique: the queue worker uses this to deduplicate concurrent jobs.
     * Two jobs with the same unique ID can only run one at a time (§23-17).
     */
    public function uniqueId(): string
    {
        return $this->idempotencyKey();
    }

    /**
     * Execute the job: credit the balance and record the payout.
     *
     * Idempotent (master prompt §14 rule 13): the entire effect of the job is
     * guarded by the ledger's unique idempotency_key — a duplicate dispatch,
     * webhook replay or queue retry is a guaranteed no-op, and a crash between
     * steps is rolled back atomically so no partial state can persist.
     */
    public function handle(): void
    {
        if (MoneyMath::compare(MoneyMath::normalize($this->amount), '0') <= 0) {
            return;
        }

        $key = $this->idempotencyKey();
        $amount = MoneyMath::normalize($this->amount);

        DB::transaction(function () use ($key, $amount) {
            // 1. Replay guard (unique index enforces this at the DB level too).
            if (PayoutLedger::where('idempotency_key', $key)->exists()) {
                return;
            }

            // 2. Lock the user row (race-condition guard, §23 scenario 17).
            $user = User::whereKey($this->userId)->lockForUpdate()->first();
            if (! $user) {
                return;
            }

            // 3. Append the ledger entry (source of truth).
            PayoutLedger::create([
                'user_id' => $user->id,
                'order_id' => $this->orderId,
                'reward_type' => $this->rewardType,
                'amount' => $amount,
                'status' => 'completed',
                'description' => $this->description,
                'processed_at' => now(),
                'idempotency_key' => $key,
                'source' => 'order_paid',
                'rule_version' => app(\App\Services\RateResolverService::class)->activeVersionString(),
                'currency' => \App\Models\Setting::get('currency', 'IRR'),
            ]);

            // 4. Credit the balance with exact decimal math.
            $user->forceFill(['balance' => MoneyMath::add((string) $user->balance, $amount)])
                ->save();

            // 5. Record the reward event (append-only history).
            Reward::create([
                'user_id' => $user->id,
                'order_id' => $this->orderId,
                'type' => $this->rewardType,
                'amount' => $amount,
                'status' => 'completed',
                'rule_version' => app(\App\Services\RateResolverService::class)->activeVersionString(),
            ]);
        });
    }

    /**
     * Handle a job failure after all retries are exhausted.
     */
    public function failed(\Throwable $exception): void
    {
        \Log::error('ProcessReward job failed', [
            'user_id' => $this->userId,
            'order_id' => $this->orderId,
            'reward_type' => $this->rewardType,
            'amount' => $this->amount,
            'idempotency_key' => $this->idempotencyKey(),
            'error' => $exception->getMessage(),
        ]);
    }
}
