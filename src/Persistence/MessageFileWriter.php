<?php

declare(strict_types=1);

namespace App\Persistence;

use App\IO\StreamException;
use App\IO\StreamWriter;

/**
 * Appends messages to the output file, one LF-terminated line each. Owns the file
 * handle: whoever creates a writer calls close() when done with it.
 */
final class MessageFileWriter
{
    /** @var resource|null null once closed */
    private $file;

    private bool $writeFailed = false;

    /**
     * @throws PersistenceException if the file cannot be opened or ends in an incomplete line
     */
    public function __construct(
        string $path,
        private readonly StreamWriter $streamWriter,
    ) {
        self::assertEndsWithCompleteLine($path);

        // Binary mode: no platform-specific newline translation.
        $file = @fopen($path, 'ab');

        if ($file === false) {
            throw new PersistenceException(sprintf('Cannot open output file "%s"', $path));
        }

        $this->file = $file;
    }

    /**
     * @throws PersistenceException
     */
    public function append(string $message): void
    {
        if ($this->file === null) {
            throw new PersistenceException('Output file is already closed');
        }

        // A failed write may have left part of a line behind; appending would merge two messages.
        if ($this->writeFailed) {
            throw new PersistenceException('Output file is unusable after a failed write: check it and restart');
        }

        try {
            $this->streamWriter->writeAll($this->file, $message . "\n");
        } catch (StreamException $exception) {
            $this->writeFailed = true;

            throw new PersistenceException('Cannot write output file: ' . $exception->getMessage(), previous: $exception);
        }

        if (!fflush($this->file)) {
            $this->writeFailed = true;

            throw new PersistenceException('Cannot flush output file');
        }
    }

    /**
     * Safe to call more than once. No data is pending here, as append() flushes every message.
     */
    public function close(): void
    {
        if ($this->file !== null) {
            fclose($this->file);
            $this->file = null;
        }
    }

    /**
     * An unterminated last line means an interrupted write or an external change. It is
     * reported rather than repaired, so that someone can check what is missing.
     *
     * @throws PersistenceException
     */
    private static function assertEndsWithCompleteLine(string $path): void
    {
        clearstatcache(true, $path);

        // A missing or empty file is fine; so is a device or pipe, which has no content to check.
        if (!is_file($path) || ($size = filesize($path)) === 0) {
            return;
        }

        $lastByte = $size === false ? false : @file_get_contents($path, offset: $size - 1);

        if ($lastByte === false) {
            throw new PersistenceException(sprintf('Cannot read output file "%s"', $path));
        }

        if ($lastByte !== "\n") {
            throw new PersistenceException(sprintf('Output file "%s" does not end with a line feed', $path));
        }
    }
}
