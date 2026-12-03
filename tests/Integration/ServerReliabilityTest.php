<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;

final class ServerReliabilityTest extends IntegrationTestCase
{
    public function testReassemblesFramesSentOneByteAtATime(): void
    {
        $connection = $this->connect();

        foreach (str_split($this->frame('PAYMENT|1|1.00|EUR') . $this->frame('END')) as $byte) {
            fwrite($connection, $byte);
            usleep(2_000);
        }

        fclose($connection);
        $this->awaitClosedConnections();

        self::assertSame("PAYMENT|1|1.00|EUR\nEND\n", $this->outputFile());
    }

    public function testKeepsProcessingAfterControlMessage(): void
    {
        $this->send($this->frame('END') . $this->frame('PAYMENT|1|1.00|EUR'));
        $this->awaitClosedConnections();

        self::assertSame("END\nPAYMENT|1|1.00|EUR\n", $this->outputFile());
        self::assertSame([['PAYMENT', '1', '1.00', 'EUR']], $this->storedTransactions());
    }

    public function testRejectsInvalidFrameAndServesNextClient(): void
    {
        $this->send($this->frame('PAYMENT|1|1.00|EUR') . "\x00\x00" . $this->frame('REFUND|2|2.00|EUR'));
        $this->awaitClosedConnections(1);
        $this->send($this->frame('PAYMENT|3|3.00|EUR'));
        $this->awaitClosedConnections(2);

        self::assertStringContainsString('Invalid frame: Invalid payload length 0', $this->server->log());
        self::assertSame("PAYMENT|1|1.00|EUR\nPAYMENT|3|3.00|EUR\n", $this->outputFile());
    }

    public function testRejectsTruncatedPayload(): void
    {
        $this->send("\x00\x09END");
        $this->awaitClosedConnections();

        self::assertStringContainsString('Truncated payload: expected 9 bytes, got 3', $this->server->log());
        self::assertSame('', $this->outputFile());
    }

    public function testContinuesAfterInvalidMessageContent(): void
    {
        $this->send(
            $this->frame('PAYMENT|1|ABC|EUR')
            . $this->frame("two\nlines")
            . $this->frame('PAYMENT|2|2.00|EUR'),
        );
        $this->awaitClosedConnections();

        // The malformed transaction reaches the file only; the multi-line message reaches neither.
        self::assertSame("PAYMENT|1|ABC|EUR\nPAYMENT|2|2.00|EUR\n", $this->outputFile());
        self::assertSame([['PAYMENT', '2', '2.00', 'EUR']], $this->storedTransactions());
        self::assertStringContainsString('Message rejected', $this->server->log());
    }

    public function testDropsStalledClient(): void
    {
        $stalled = $this->connect();
        fwrite($stalled, "\x00\x09END");
        $this->awaitClosedConnections(1);
        fclose($stalled);

        $this->send($this->frame('END'));
        $this->awaitClosedConnections(2);

        self::assertStringContainsString('Stream read timed out', $this->server->log());
        self::assertSame("END\n", $this->outputFile());
    }

    public function testSurvivesDatabaseFailure(): void
    {
        (new PDO('sqlite:' . $this->directory->file('transactions.db')))->exec('DROP TABLE transactions');

        $this->send($this->frame('PAYMENT|1|1.00|EUR'));
        $this->awaitClosedConnections(1);
        $this->send($this->frame('END'));
        $this->awaitClosedConnections(2);

        self::assertStringContainsString('Persistence failure: Cannot insert transaction', $this->server->log());
        self::assertSame("PAYMENT|1|1.00|EUR\nEND\n", $this->outputFile());
    }

    #[RequiresPhpExtension('pcntl')]
    #[TestWith([SIGINT])]
    #[TestWith([SIGTERM])]
    public function testStopsCleanlyOnSignal(int $signal): void
    {
        // The signal interrupts the wait for connections, which must not count as a failure.
        $this->server->signal($signal);

        self::assertSame(0, $this->server->waitForExit(), $this->server->log());
        self::assertStringContainsString('Server stopped', $this->server->log());
    }

    #[RequiresPhpExtension('pcntl')]
    public function testStopsCleanlyWhileClientIsStalled(): void
    {
        $stalled = $this->connect();
        // One complete frame, then part of the next one, with the connection left open.
        fwrite($stalled, $this->frame('END') . "\x00\x09END");
        $this->server->waitForLog('/Client connected/');

        $this->server->signal(SIGTERM);

        self::assertSame(0, $this->server->waitForExit(), $this->server->log());
        fclose($stalled);
        self::assertStringContainsString('Server stopped', $this->server->log());
    }
}
