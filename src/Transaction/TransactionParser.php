<?php

declare(strict_types=1);

namespace App\Transaction;

final class TransactionParser
{
    private const string DELIMITER = '|';
    private const int FIELD_COUNT = 4;

    /** Valid messages that carry no transaction. They do not end the connection. */
    private const array CONTROL_MESSAGES = ['END', 'KRAJ'];

    /**
     * @param string $message UTF-8 text
     *
     * @return Transaction|null null for a control message
     *
     * @throws InvalidTransactionException
     */
    public function parse(string $message): ?Transaction
    {
        if (in_array($message, self::CONTROL_MESSAGES, true)) {
            return null;
        }

        $fields = explode(self::DELIMITER, $message);

        if (count($fields) !== self::FIELD_COUNT) {
            throw new InvalidTransactionException(
                sprintf('expected %d fields, got %d', self::FIELD_COUNT, count($fields)),
            );
        }

        return new Transaction(...$fields);
    }
}
