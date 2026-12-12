<?php

namespace Tests\Unit;

use App\Support\MoneyMath;
use PHPUnit\Framework\TestCase;

/**
 * Phase 1 — MoneyMath edge cases (master prompt §14 rule 14: «float ممنوب»).
 *
 * Pure unit tests: no application bootstrap required.
 */
class MoneyMathTest extends TestCase
{
    public function test_normalize_null_and_empty_string(): void
    {
        $this->assertSame('0.00', MoneyMath::normalize(null));
        $this->assertSame('0.00', MoneyMath::normalize(''));
    }

    public function test_normalize_int_float_and_string(): void
    {
        $this->assertSame('12.34', MoneyMath::normalize(12.34));
        $this->assertSame('100.00', MoneyMath::normalize('100'));
        $this->assertSame('-5.50', MoneyMath::normalize(-5.5));
        $this->assertSame('0.00', MoneyMath::normalize(0));
    }

    public function test_add_avoids_float_drift(): void
    {
        // The classic float failure: 0.1 + 0.2 !== 0.3 in IEEE-754.
        $this->assertSame('0.30', MoneyMath::add('0.1', '0.2'));
        $this->assertSame('100.10', MoneyMath::add('99.99', '0.11'));
        $this->assertSame('19.99', MoneyMath::add('9.99', '10.00'));
    }

    public function test_sub_and_negative_results(): void
    {
        $this->assertSame('9.99', MoneyMath::sub('10.00', '0.01'));
        $this->assertSame('-5.00', MoneyMath::sub('0.00', '5.00'));
    }

    public function test_mul_rounds_at_scale(): void
    {
        $this->assertSame('123.45', MoneyMath::mul('12.345', '10.00'));
        $this->assertSame('25.00', MoneyMath::mul('100.00', '0.25'));
        $this->assertSame('0.00', MoneyMath::mul('100.00', '0'));
    }

    public function test_div_by_zero_is_safe(): void
    {
        $this->assertSame('0', MoneyMath::div('100', '0'));
        $this->assertSame('0', MoneyMath::div('100', '0.00'));
    }

    public function test_div_precision(): void
    {
        $this->assertSame('33.33', MoneyMath::div('100', '3'));
        $this->assertSame('2.50', MoneyMath::div('10', '4'));
        // Higher scale for pro-rata ratios (OrderRefundService uses 6dp).
        $this->assertSame('0.333333', MoneyMath::div('1', '3', 6));
    }

    public function test_percent_workhorse(): void
    {
        $this->assertSame('10.00', MoneyMath::percent('100.00', '10'));
        $this->assertSame('5.00', MoneyMath::percent('100.00', '5'));
        $this->assertSame('0.00', MoneyMath::percent('100.00', '0'));
        // 33.33% of 100 — rounded half away from zero at 2dp.
        $this->assertSame('33.33', MoneyMath::percent('100.00', '33.33'));
    }

    public function test_compare(): void
    {
        $this->assertSame(1, MoneyMath::compare('1.00', '0.99'));
        $this->assertSame(0, MoneyMath::compare('1.00', '1.00'));
        $this->assertSame(-1, MoneyMath::compare('0.99', '1.00'));
        $this->assertSame(0, MoneyMath::compare('0', '0.00'));
        $this->assertSame(-1, MoneyMath::compare('-0.01', '0'));
    }

    public function test_very_large_amounts_do_not_overflow(): void
    {
        $big = '9999999999999999.99';
        $this->assertSame('10000000000000000.98', MoneyMath::add($big, '0.99'));
        $this->assertSame(1, MoneyMath::compare($big, '9999999999999999.98'));
    }
}