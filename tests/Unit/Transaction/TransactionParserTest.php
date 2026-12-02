<?php

declare(strict_types=1);

namespace Tests\Unit\Transaction;

use App\Transaction\InvalidTransactionException;
use App\Transaction\TransactionParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TransactionParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function validTransactions(): iterable
    {
        yield 'payment' => ['PAYMENT', '12345', '100.50', 'HRK'];
        yield 'Croatian ID' => ['STORNO', 'žćčšđ', '42.00', 'EUR'];
        yield 'leading zeros' => ['PAYMENT', '000123', '007.10', 'EUR'];
        yield 'negative amount' => ['REFUND', 'A1', '-100.50', 'EUR'];
        yield 'signed integer amount' => ['PAYMENT', 'A1', '+5', 'EUR'];
        yield 'long fraction' => ['PAYMENT', 'A1', '0.000000000000000001', 'EUR'];
        yield 'numeric currency' => ['PAYMENT', 'A1', '1', '978'];
    }

    #[DataProvider('validTransactions')]
    public function testParsesValidTransactionPreservingEveryField(
        string $type,
        string $id,
        string $amount,
        string $currency,
    ): void {
        $transaction = (new TransactionParser())->parse("$type|$id|$amount|$currency");

        self::assertNotNull($transaction);
        self::assertSame(
            [$type, $id, $amount, $currency],
            [$transaction->type, $transaction->transactionId, $transaction->amount, $transaction->currency],
        );
    }

    #[TestWith(['END'])]
    #[TestWith(['KRAJ'])]
    public function testRecognizesControlMessage(string $message): void
    {
        self::assertNull((new TransactionParser())->parse($message));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidMessages(): iterable
    {
        yield 'unknown single field' => ['HELLO', 'expected 4 fields, got 1'];
        yield 'lowercase control message' => ['end', 'expected 4 fields, got 1'];
        yield 'missing field' => ['PAYMENT|1|1.00', 'expected 4 fields, got 3'];
        yield 'additional field' => ['PAYMENT|1|1.00|EUR|x', 'expected 4 fields, got 5'];
        yield 'empty type' => ['|1|1.00|EUR', 'transaction type'];
        yield 'empty ID' => ['PAYMENT||1.00|EUR', 'transaction ID'];
        yield 'ID with space' => ['PAYMENT|1 2|1.00|EUR', 'transaction ID'];
        yield 'text amount' => ['PAYMENT|1|ABC|EUR', 'amount'];
        yield 'NaN' => ['PAYMENT|1|NaN|EUR', 'amount'];
        yield 'Infinity' => ['PAYMENT|1|Infinity|EUR', 'amount'];
        yield 'exponent' => ['PAYMENT|1|1e3|EUR', 'amount'];
        yield 'decimal comma' => ['PAYMENT|1|1,00|EUR', 'amount'];
        yield 'missing integer part' => ['PAYMENT|1|.5|EUR', 'amount'];
        yield 'long currency' => ['PAYMENT|1|1.00|EURO', 'currency'];
        yield 'lowercase currency' => ['PAYMENT|1|1.00|eur', 'currency'];
        yield 'mixed currency' => ['PAYMENT|1|1.00|E12', 'currency'];
        yield 'empty currency' => ['PAYMENT|1|1.00|', 'currency'];
        yield 'trailing NUL' => ["PAYMENT|1|1.00|EUR\0", 'currency'];
    }

    #[DataProvider('invalidMessages')]
    public function testRejectsInvalidMessageForTheRightReason(string $message, string $reason): void
    {
        $this->expectException(InvalidTransactionException::class);
        $this->expectExceptionMessage($reason);

        (new TransactionParser())->parse($message);
    }
}
