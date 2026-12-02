<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

final class ClientServerTest extends IntegrationTestCase
{
    private const string SAMPLES = __DIR__ . '/../../samples/';
    private const string FIXTURES = __DIR__ . '/../Fixtures/';

    /**
     * @return iterable<string, array{string, string, list<list<string>>}>
     */
    public static function samples(): iterable
    {
        yield 'ASCII' => ['sample-input-ascii.bin', 'expected-output-ascii.txt', [
            ['PAYMENT', '12345', '100.50', 'HRK'],
            ['REFUND', '98765', '42.00', 'EUR'],
        ]];
        yield 'Croatian' => ['sample-input-hr.bin', 'expected-output-hr.txt', [
            ['UPLATA', 'ČĆŽŠĐ', '100.50', 'HRK'],
            ['STORNO', 'žćčšđ', '42.00', 'EUR'],
        ]];
    }

    /**
     * @param list<list<string>> $transactions
     */
    #[DataProvider('samples')]
    public function testProcessesProvidedSample(string $sample, string $expected, array $transactions): void
    {
        $client = $this->runClient(self::SAMPLES . $sample);
        $this->awaitClosedConnections();

        self::assertSame(0, $client->waitForExit(), $client->log());
        self::assertStringEqualsFile(self::FIXTURES . $expected, $this->outputFile());
        self::assertSame($transactions, $this->storedTransactions());
    }

    public function testAppendsAcrossSequentialClients(): void
    {
        $this->runClient(self::SAMPLES . 'sample-input-ascii.bin');
        $this->runClient(self::SAMPLES . 'sample-input-hr.bin');
        $this->awaitClosedConnections(2);

        self::assertSame(
            file_get_contents(self::FIXTURES . 'expected-output-ascii.txt')
            . file_get_contents(self::FIXTURES . 'expected-output-hr.txt'),
            $this->outputFile(),
        );
        self::assertCount(4, $this->storedTransactions());
    }

    public function testEmptyInputFileSucceeds(): void
    {
        file_put_contents($this->directory->file('empty.bin'), '');

        $client = $this->runClient($this->directory->file('empty.bin'));
        $this->awaitClosedConnections();

        self::assertSame(0, $client->waitForExit(), $client->log());
        self::assertSame('', $this->outputFile());
    }

    public function testClientReportsMalformedInputAfterSendingPrecedingFrames(): void
    {
        file_put_contents($this->directory->file('bad.bin'), $this->frame('END') . "\x00\x05AB");

        $client = $this->runClient($this->directory->file('bad.bin'));
        $this->awaitClosedConnections();

        self::assertSame(1, $client->waitForExit());
        self::assertStringContainsString('Truncated payload: expected 5 bytes, got 2', $client->log());
        self::assertSame("END\n", $this->outputFile());
    }

    public function testClientReportsMissingInputFile(): void
    {
        $client = $this->runClient($this->directory->file('missing.bin'));

        self::assertSame(1, $client->waitForExit());
        self::assertStringContainsString('Cannot open input file', $client->log());
    }

    public function testClientReportsUnreachableServer(): void
    {
        $this->server->kill();

        $client = $this->runClient(self::SAMPLES . 'sample-input-ascii.bin');

        self::assertSame(1, $client->waitForExit());
        self::assertStringContainsString('Cannot connect', $client->log());
    }

    public function testClientRejectsInvalidArguments(): void
    {
        $client = $this->start('client.php', ['--input=x', '--port=70000']);

        self::assertSame(2, $client->waitForExit());
        self::assertStringContainsString('--port must be an integer', $client->log());
    }

    public function testServerRefusesToUseDatabaseAsOutputFile(): void
    {
        $database = $this->directory->file('transactions.db');
        $before = file_get_contents($database);

        $second = $this->start('server.php', ['--port=0', '--output=' . $database, '--db=' . $database]);

        self::assertSame(2, $second->waitForExit());
        self::assertStringContainsString('must not refer to the same file', $second->log());
        self::assertSame($before, file_get_contents($database));
    }

    public function testServerReportsPortInUse(): void
    {
        $second = $this->start('server.php', [
            '--port=' . $this->port,
            '--output=' . $this->directory->file('second.txt'),
            '--db=' . $this->directory->file('second.db'),
        ]);

        self::assertSame(1, $second->waitForExit());
        self::assertStringContainsString('Cannot listen', $second->log());
    }
}
