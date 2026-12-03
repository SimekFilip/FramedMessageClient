<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\IO\StreamWriter;
use App\Persistence\MessageFileWriter;
use App\Persistence\PersistenceException;
use App\Persistence\TransactionRepository;
use App\Transaction\Transaction;
use PHPUnit\Framework\TestCase;
use Tests\Support\TemporaryDirectory;

final class PersistenceTest extends TestCase
{
    private const string SCHEMA = __DIR__ . '/../../../database/schema.sql';

    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testKeepsExactValuesAndDuplicatesAcrossReopening(): void
    {
        $path = $this->directory->file('test.db');
        $transaction = new Transaction('UPLATA', '00ČĆ', '100.50', 'EUR');

        TransactionRepository::open($path, self::SCHEMA)->insert($transaction);
        TransactionRepository::open($path, self::SCHEMA)->insert($transaction);

        self::assertEquals([$transaction, $transaction], TransactionRepository::open($path, self::SCHEMA)->findAll());
    }

    public function testKeepsLeadingZerosOfNumericCurrencyCode(): void
    {
        $repository = TransactionRepository::open($this->directory->file('test.db'), self::SCHEMA);
        $repository->insert(new Transaction('PAYMENT', '1', '1.00', '008'));

        self::assertSame('008', $repository->findAll()[0]->currency);
    }

    public function testReportsUnusableDatabase(): void
    {
        $this->expectException(PersistenceException::class);

        TransactionRepository::open($this->directory->file('missing/test.db'), self::SCHEMA);
    }

    public function testAppendsLinesWithoutTruncating(): void
    {
        $path = $this->directory->file('output.txt');
        file_put_contents($path, "existing\n");

        (new MessageFileWriter($path, new StreamWriter()))->append('Č');

        self::assertSame("existing\nČ\n", file_get_contents($path));
    }

    public function testAcceptsExistingEmptyOutputFile(): void
    {
        $path = $this->directory->file('output.txt');
        touch($path);

        (new MessageFileWriter($path, new StreamWriter()))->append('END');

        self::assertSame("END\n", file_get_contents($path));
    }

    public function testRejectsOutputFileEndingInIncompleteLineWithoutChangingIt(): void
    {
        $path = $this->directory->file('output.txt');
        file_put_contents($path, "first\nprevious");

        try {
            new MessageFileWriter($path, new StreamWriter());
            self::fail('An incomplete last line must be rejected');
        } catch (PersistenceException $exception) {
            self::assertStringContainsString('does not end with a line feed', $exception->getMessage());
        }

        self::assertSame("first\nprevious", file_get_contents($path));
    }

    public function testRefusesToWriteAfterClose(): void
    {
        $writer = new MessageFileWriter($this->directory->file('output.txt'), new StreamWriter());
        $writer->close();
        $writer->close();

        $this->expectException(PersistenceException::class);
        $this->expectExceptionMessage('already closed');

        $writer->append('END');
    }

    public function testReportsUnopenableOutputFile(): void
    {
        $this->expectException(PersistenceException::class);

        new MessageFileWriter($this->directory->file('missing/output.txt'), new StreamWriter());
    }

    public function testRefusesFurtherWritesAfterFailedWrite(): void
    {
        if (!file_exists('/dev/full')) {
            self::markTestSkipped('Requires /dev/full');
        }

        $writer = new MessageFileWriter('/dev/full', new StreamWriter());

        try {
            $writer->append('message');
            self::fail('Writing to a full device must fail');
        } catch (PersistenceException $exception) {
            self::assertStringContainsString('Cannot write output file', $exception->getMessage());
        }

        $this->expectException(PersistenceException::class);
        $this->expectExceptionMessage('unusable after a failed write');

        $writer->append('next');
    }
}
