<?php

namespace App\Jobs;

use App\Models\PayoutLedger;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessReward implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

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
     */
    public function __construct(
        public int $userId,
        public ?int $orderId,
        public string $rewardType,
        public float $amount,
        public string $description,
    ) {}

    /**
     * Execute the job: credit the balance and record the payout.
     */
    public function handle(): void
    {
        $user = User::find($this->userId);

        if (! $user || $this->amount <= 0) {
            return;
        }

        $user->increment('balance', $this->amount);

        PayoutLedger::create([
            'user_id' => $user->id,
            'order_id' => $this->orderId,
            'reward_type' => $this->rewardType,
            'amount' => $this->amount,
            'status' => 'completed',
            'description' => $this->description,
            'processed_at' => now(),
        ]);

        Reward::create([
            'user_id' => $user->id,
            'order_id' => $this->orderId,
            'type' => $this->rewardType,
            'amount' => $this->amount,
            'status' => 'completed',
        ]);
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
            'error' => $exception->getMessage(),
        ]);
    }
}
