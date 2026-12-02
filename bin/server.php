#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Cli\Options;
use App\Cli\StoragePaths;
use App\Encoding\EncodingConverter;
use App\IO\StreamReader;
use App\IO\StreamWriter;
use App\Logging\Logger;
use App\Persistence\MessageFileWriter;
use App\Persistence\TransactionRepository;
use App\Protocol\FrameReader;
use App\Server\MessageProcessor;
use App\Server\Server;
use App\Transaction\TransactionParser;

/** @var list<string> $argv */
require __DIR__ . '/../vendor/autoload.php';

const USAGE = <<<'TEXT'
    Usage: php bin/server.php [options]

      --host=HOST         listen address (default: 127.0.0.1)
      --port=PORT         listen port, 0 picks a free one (default: 9000)
      --output=FILE       UTF-8 output file (default: var/transactions.txt)
      --db=FILE           SQLite database (default: var/transactions.db)
      --io-timeout=SEC    idle timeout of a client connection (default: 30)
      --help              show this help

    Exit codes: 0 stopped by signal, 1 startup or listening failure, 2 invalid arguments

    TEXT;

$arguments = array_slice($argv, 1);

if (in_array('--help', $arguments, true)) {
    echo USAGE;
    exit(0);
}

$logger = new Logger(STDERR);
$root = dirname(__DIR__);

try {
    $options = Options::parse($arguments, [
        'host' => '127.0.0.1',
        'port' => '9000',
        'output' => $root . '/var/transactions.txt',
        'db' => $root . '/var/transactions.db',
        'io-timeout' => '30',
    ]);
    $host = $options->string('host');
    $port = $options->integer('port', 0, 65535);
    $outputPath = $options->string('output');
    $databasePath = $options->string('db');
    StoragePaths::assertSeparate($outputPath, $databasePath);
    $ioTimeout = $options->integer('io-timeout', 1, 3600);
} catch (InvalidArgumentException $exception) {
    $logger->error($exception->getMessage() . ' (see --help)');
    exit(2);
}

try {
    $fileWriter = new MessageFileWriter($outputPath, new StreamWriter());

    try {
        $server = new Server(
            new FrameReader(new StreamReader()),
            new MessageProcessor(
                new EncodingConverter(),
                $fileWriter,
                new TransactionParser(),
                TransactionRepository::open($databasePath, $root . '/database/schema.sql'),
                $logger,
            ),
            $logger,
            $ioTimeout,
        );

        // pcntl is optional; without it a signal simply terminates the process.
        if (extension_loaded('pcntl')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, static fn () => $server->stop());
            pcntl_signal(SIGTERM, static fn () => $server->stop());
        }

        $server->run($host, $port);
    } finally {
        $fileWriter->close();
    }
} catch (RuntimeException $exception) {
    $logger->error($exception->getMessage());
    exit(1);
}
