<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Persistence\TransactionRepository;
use App\Transaction\Transaction;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PhpProcess;
use Tests\Support\TemporaryDirectory;

/**
 * Starts a real server on a free port with a temporary output file and database.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected TemporaryDirectory $directory;
    protected PhpProcess $server;
    protected int $port;

    /** @var list<PhpProcess> */
    private array $processes = [];

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->server = $this->start('server.php', [
            '--port=0',
            '--output=' . $this->directory->file('output.txt'),
            '--db=' . $this->directory->file('transactions.db'),
            '--io-timeout=1',
        ]);
        $this->port = (int) $this->server->waitForLog('/listening on 127\.0\.0\.1:(\d+)/')[0];
    }

    protected function tearDown(): void
    {
        $failure = null;

        // One process that cannot be stopped must not leave the others or the files behind.
        foreach ($this->processes as $process) {
            try {
                $process->kill();
            } catch (RuntimeException $exception) {
                $failure ??= $exception;
            }
        }

        $this->directory->remove();

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * @param list<string> $arguments
     */
    protected function start(string $script, array $arguments): PhpProcess
    {
        $log = $this->directory->file('process-' . count($this->processes) . '.log');

        return $this->processes[] = new PhpProcess($script, $arguments, $log);
    }

    protected function runClient(string $inputPath): PhpProcess
    {
        $client = $this->start('client.php', ['--input=' . $inputPath, '--port=' . $this->port]);
        $client->waitForExit();

        return $client;
    }

    /**
     * @return resource a raw connection, for sending what the real client never would
     */
    protected function connect()
    {
        $connection = stream_socket_client('tcp://127.0.0.1:' . $this->port, $errorCode, $errorMessage, 5);
        self::assertIsResource($connection, (string) $errorMessage);

        return $connection;
    }

    protected function send(string $bytes): void
    {
        $connection = $this->connect();
        fwrite($connection, $bytes);
        fclose($connection);
    }

    protected function frame(string $payload): string
    {
        return pack('n', strlen($payload)) . $payload;
    }

    /**
     * Blocks until the server has finished with $count connections.
     */
    protected function awaitClosedConnections(int $count = 1): void
    {
        $this->server->waitForLog('/Connection closed/', $count);
    }

    protected function outputFile(): string
    {
        return (string) file_get_contents($this->directory->file('output.txt'));
    }

    /**
     * @return list<list<string>>
     */
    protected function storedTransactions(): array
    {
        $repository = TransactionRepository::open(
            $this->directory->file('transactions.db'),
            dirname(__DIR__, 2) . '/database/schema.sql',
        );

        return array_map(
            static fn (Transaction $t): array => [$t->type, $t->transactionId, $t->amount, $t->currency],
            $repository->findAll(),
        );
    }
}
