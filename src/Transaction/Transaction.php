<?php

declare(strict_types=1);

namespace App\Transaction;

/**
 * A validated transaction. All fields stay strings so that leading zeros and the
 * exact decimal representation of the amount are preserved.
 */
final readonly class Transaction
{
    private const string ALPHANUMERIC = '/\A[\p{L}\p{Nd}]+\z/u';
    private const string DECIMAL = '/\A[+-]?[0-9]+(?:\.[0-9]+)?\z/';
    private const string CURRENCY = '/\A(?:[A-Z]{3}|[0-9]{3})\z/';

    /**
     * @throws InvalidTransactionException
     */
    public function __construct(
        public string $type,
        public string $transactionId,
        public string $amount,
        public string $currency,
    ) {
        self::assertMatches(self::ALPHANUMERIC, $type, 'transaction type must be alphanumeric');
        self::assertMatches(self::ALPHANUMERIC, $transactionId, 'transaction ID must be alphanumeric');
        self::assertMatches(self::DECIMAL, $amount, 'amount must be a plain decimal number');
        self::assertMatches(self::CURRENCY, $currency, 'currency must be three uppercase letters or three digits');
    }

    private static function assertMatches(string $pattern, string $value, string $error): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidTransactionException($error);
        }
    }
}
