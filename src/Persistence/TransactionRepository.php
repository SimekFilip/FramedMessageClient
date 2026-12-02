<?php

declare(strict_types=1);

namespace App\Persistence;

use App\Transaction\Transaction;
use PDO;
use PDOException;

final readonly class TransactionRepository
{
    private function __construct(
        private PDO $pdo,
    ) {
    }

    /**
     * Opens the SQLite database, creating it and its table when missing.
     *
     * @throws PersistenceException
     */
    public static function open(string $databasePath, string $schemaPath): self
    {
        $schema = @file_get_contents($schemaPath);

        if ($schema === false) {
            throw new PersistenceException(sprintf('Cannot read database schema "%s"', $schemaPath));
        }

        try {
            $pdo = new PDO('sqlite:' . $databasePath, options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->exec($schema);
        } catch (PDOException $exception) {
            throw new PersistenceException('Cannot initialize database: ' . $exception->getMessage(), previous: $exception);
        }

        return new self($pdo);
    }

    /**
     * @throws PersistenceException
     */
    public function insert(Transaction $transaction): void
    {
        try {
            $this->pdo
                ->prepare(
                    'INSERT INTO transactions (transaction_type, transaction_id, amount, currency)
                     VALUES (?, ?, ?, ?)',
                )
                ->execute([
                    $transaction->type,
                    $transaction->transactionId,
                    $transaction->amount,
                    $transaction->currency,
                ]);
        } catch (PDOException $exception) {
            throw new PersistenceException('Cannot insert transaction: ' . $exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @return list<Transaction> in insertion order
     *
     * @throws PersistenceException
     */
    public function findAll(): array
    {
        try {
            $statement = $this->pdo->prepare(
                'SELECT transaction_type, transaction_id, amount, currency FROM transactions ORDER BY id',
            );
            $statement->execute();
            /** @var list<array{string, string, string, string}> $rows */
            $rows = $statement->fetchAll(PDO::FETCH_NUM);
        } catch (PDOException $exception) {
            throw new PersistenceException('Cannot read transactions: ' . $exception->getMessage(), previous: $exception);
        }

        return array_map(static fn (array $row): Transaction => new Transaction(...$row), $rows);
    }
}
