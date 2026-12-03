<?php

declare(strict_types=1);

namespace Tests\Unit\Cli;

use App\Cli\StoragePaths;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\Support\TemporaryDirectory;

final class StoragePathsTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsDifferentFilesWhetherOrNotTheyExist(): void
    {
        StoragePaths::assertSeparate($this->directory->file('out.txt'), $this->directory->file('data.db'));

        touch($this->directory->file('out.txt'));
        touch($this->directory->file('data.db'));

        StoragePaths::assertSeparate($this->directory->file('out.txt'), $this->directory->file('data.db'));
    }

    #[TestWith(['data.db'])]
    #[TestWith(['./data.db'])]
    #[TestWith(['data.db-journal'])]
    public function testRejectsSameFileThatDoesNotExistYet(string $output): void
    {
        $this->assertRejected($this->directory->file($output), $this->directory->file('data.db'));
    }

    public function testRejectsSymbolicLinkToDatabase(): void
    {
        touch($this->directory->file('data.db'));
        symlink($this->directory->file('data.db'), $this->directory->file('link'));

        $this->assertRejected($this->directory->file('link'), $this->directory->file('data.db'));
    }

    public function testRejectsRelativeSymbolicLinkToMissingDatabase(): void
    {
        symlink('data.db', $this->directory->file('link'));

        $this->assertRejected($this->directory->file('link'), $this->directory->file('data.db'));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function sideFilesOfLinkedDatabase(): iterable
    {
        foreach (['existing' => true, 'missing' => false] as $state => $exists) {
            foreach (['-journal', '-wal', '-shm'] as $suffix) {
                yield "$state target, real.db$suffix" => [$exists, 'real.db' . $suffix];
                yield "$state target, alias.db$suffix" => [$exists, 'alias.db' . $suffix];
            }
        }
    }

    #[DataProvider('sideFilesOfLinkedDatabase')]
    public function testRejectsSideFileOfLinkedDatabase(bool $targetExists, string $output): void
    {
        if ($targetExists) {
            touch($this->directory->file('real.db'));
        }

        symlink('real.db', $this->directory->file('alias.db'));

        $this->assertRejected($this->directory->file($output), $this->directory->file('alias.db'));
    }

    public function testRejectsPathThroughLinkedDirectory(): void
    {
        symlink($this->directory->path, $this->directory->file('alias'));

        $this->assertRejected($this->directory->file('alias/data.db'), $this->directory->file('data.db'));
    }

    public function testRejectsHardLinkToDatabase(): void
    {
        touch($this->directory->file('data.db'));
        link($this->directory->file('data.db'), $this->directory->file('hard'));

        $this->assertRejected($this->directory->file('hard'), $this->directory->file('data.db'));
    }

    #[TestWith(['out.txt', 'file:data.db'])]
    #[TestWith(['file:///tmp/data.db', 'data.db'])]
    public function testRejectsUri(string $output, string $database): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not a URI');

        StoragePaths::assertSeparate($output, $database);
    }

    public function testRejectsInMemoryDatabase(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('would not persist');

        StoragePaths::assertSeparate($this->directory->file('out.txt'), ':memory:');
    }

    private function assertRejected(string $output, string $database): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not refer to the same file');

        StoragePaths::assertSeparate($output, $database);
    }
}
