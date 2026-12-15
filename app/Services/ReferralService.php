<?php

namespace App\Services;

use App\Jobs\ProcessReward;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Support\Str;

class ReferralService
{
    /**
     * Generate a short, unique referral code for a user.
     */
    public function generateCode(User $user): string
    {
        if ($user->referral_code) {
            return $user->referral_code;
        }

        do {
            $code = strtoupper(Str::random(8));
        } while (User::where('referral_code', $code)->exists());

        $user->update(['referral_code' => $code]);

        return $code;
    }

    /**
     * Full public referral link for a user.
     */
    public function link(User $user): string
    {
        return url('/register?ref=' . $this->generateCode($user));
    }

    /**
     * Find a valid referrer by code (case-insensitive).
     */
    public function findByCode(?string $code): ?User
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        return User::whereRaw('UPPER(referral_code) = ?', [strtoupper($code)])->first();
    }

    /**
     * Record a referral and credit the sign-up bonus.
     *
     * Creates the Referral row, links the new user's upline and awards the
     * referrer the configured signup reward.
     *
     * @return Referral|null
     */
    public function register(User $referrer, User $newUser): ?Referral
    {
        if ($referrer->id === $newUser->id) {
            return null;
        }

        // Ignore self-referral and duplicate (same pair, same status).
        $referral = Referral::updateOrCreate(
            ['referrer_id' => $referrer->id, 'referred_id' => $newUser->id],
            [
                'status' => 'completed',
                'reward_amount' => $this->signupReward(),
                'completed_at' => now(),
            ]
        );

        // Link the new user's upline for the binary tree.
        if (! $newUser->referred_by) {
            $newUser->update(['referred_by' => $referrer->id]);
        }

        if (MoneyMath::compare(MoneyMath::normalize($referral->reward_amount), '0') > 0) {
            ProcessReward::dispatch(
                $referrer->id,
                null,
                'referral_bonus',
                MoneyMath::normalize($referral->reward_amount),
                "پاداش معرفی کاربر {$newUser->name}"
            );
        }

        return $referral;
    }

    /**
     * The configured signup reward amount (0 if unset), as an exact decimal.
     */
    protected function signupReward(): string
    {
        return MoneyMath::normalize(Setting::get('referral_reward_amount', 0));
    }
}
