#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Cli\Options;
use App\Persistence\PersistenceException;
use App\Persistence\TransactionRepository;

/** @var list<string> $argv */
require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);

try {
    $path = Options::parse(array_slice($argv, 1), ['db' => $root . '/var/transactions.db'])->string('db');
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\nUsage: php bin/list-transactions.php [--db=FILE]\n");
    exit(2);
}

if (!is_file($path)) {
    fwrite(STDERR, sprintf("Database \"%s\" does not exist\n", $path));
    exit(1);
}

try {
    foreach (TransactionRepository::open($path, $root . '/database/schema.sql')->findAll() as $transaction) {
        echo implode("\t", [$transaction->type, $transaction->transactionId, $transaction->amount, $transaction->currency]), "\n";
    }
} catch (PersistenceException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
