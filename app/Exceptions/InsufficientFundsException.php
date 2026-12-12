<?php

namespace App\Exceptions;

/**
 * The requested withdrawal cannot be covered by the vendor's available
 * balance (after reserving pending requests) or violates the minimum.
 */
class InsufficientFundsException extends WalletException
{
    public static function forBalance(): self
    {
        return new self('Insufficient available balance to cover this withdrawal.');
    }

    public static function forMinimum(string $minimum): self
    {
        return new self("Minimum withdrawal amount is {$minimum}.");
    }
}
