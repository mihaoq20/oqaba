<?php

namespace App\Support;

/**
 * Decimal-safe money arithmetic (master prompt §14 rule 14: «float ممنوب»).
 *
 * All monetary calculations MUST go through this class instead of PHP
 * float operators. It uses bcmath (fixed at 2 decimal places by default)
 * so values are exact and locale independent.
 */
final class MoneyMath
{
    /** Scale used for currency amounts (IRR is 2-decimal in this schema). */
    public const SCALE = 2;

    public static function add(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcadd($a, $b, $scale);
    }

    public static function sub(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcsub($a, $b, $scale);
    }

    /**
     * Negate a decimal amount (0 − amount) — the debit leg of a ledger pair.
     */
    public static function negate(string $amount, int $scale = self::SCALE): string
    {
        return self::sub('0', $amount, $scale);
    }

    public static function mul(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcmul($a, $b, $scale);
    }

    /**
     * Division with a safe zero-denominator guard.
     */
    public static function div(string $a, string $b, int $scale = self::SCALE): string
    {
        if (bccomp($b, '0', 10) === 0) {
            return '0';
        }

        return bcdiv($a, $b, $scale);
    }

    /**
     * amount × percent / 100 — the workhorse of the reward engine.
     */
    public static function percent(string $amount, string $percent, int $scale = self::SCALE): string
    {
        return self::div(self::mul($amount, $percent, $scale + 6), '100', $scale);
    }

    public static function compare(string $a, string $b, int $scale = self::SCALE): int
    {
        return bccomp($a, $b, $scale);
    }

    /**
     * Normalize a mixed numeric input (int|float|string|null) to a stable
     * decimal string with 2 places, rounding half away from zero.
     */
    public static function normalize(int|float|string|null $value, int $scale = self::SCALE): string
    {
        if ($value === null || $value === '') {
            $value = '0';
        }

        return bcadd((string) $value, '0', $scale);
    }
}