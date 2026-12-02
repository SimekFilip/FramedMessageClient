#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Cli\Options;
use App\Client\Client;
use App\IO\StreamException;
use App\IO\StreamReader;
use App\IO\StreamWriter;
use App\Logging\Logger;
use App\Protocol\FrameReader;
use App\Protocol\InvalidFrameException;

/** @var list<string> $argv */
require __DIR__ . '/../vendor/autoload.php';

const USAGE = <<<'TEXT'
    Usage: php bin/client.php --input=FILE [options]

      --input=FILE            binary input file (required)
      --host=HOST             server host (default: 127.0.0.1)
      --port=PORT             server port (default: 9000)
      --connect-timeout=SEC   connection timeout (default: 5)
      --io-timeout=SEC        send timeout (default: 30)
      --help                  show this help

    Exit codes: 0 all frames sent, 1 input or network error, 2 invalid arguments

    TEXT;

$arguments = array_slice($argv, 1);

if (in_array('--help', $arguments, true)) {
    echo USAGE;
    exit(0);
}

$logger = new Logger(STDERR);

try {
    $options = Options::parse($arguments, [
        'input' => null,
        'host' => '127.0.0.1',
        'port' => '9000',
        'connect-timeout' => '5',
        'io-timeout' => '30',
    ]);
    $input = $options->string('input');
    $host = $options->string('host');
    $port = $options->integer('port', 1, 65535);
    $client = new Client(
        new FrameReader(new StreamReader()),
        new StreamWriter(),
        $options->integer('connect-timeout', 1, 3600),
        $options->integer('io-timeout', 1, 3600),
    );
} catch (InvalidArgumentException $exception) {
    $logger->error($exception->getMessage() . ' (see --help)');
    exit(2);
}

try {
    $sent = $client->sendFile($input, $host, $port);
} catch (InvalidFrameException $exception) {
    $logger->error('Malformed input file: ' . $exception->getMessage());
    exit(1);
} catch (StreamException $exception) {
    $logger->error($exception->getMessage());
    exit(1);
}

$logger->info(sprintf('Frames sent: %d', $sent));
