<?php

namespace App\Exceptions;

use Exception;

/**
 * Base exception for all wallet / sub-ledger domain errors (§17).
 *
 * Controllers catch this and turn it into a user-facing flash message;
 * subclasses narrow the meaning (e.g. {@see InsufficientFundsException}).
 */
class WalletException extends Exception
{
}

