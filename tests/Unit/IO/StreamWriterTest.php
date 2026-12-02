<?php

declare(strict_types=1);

namespace Tests\Unit\IO;

use App\IO\StreamException;
use App\IO\StreamWriter;
use PHPUnit\Framework\TestCase;
use Tests\Support\ScriptedStream;

final class StreamWriterTest extends TestCase
{
    public function testContinuesAfterPartialWrites(): void
    {
        // PHP retries inside fwrite() until the wrapper accepts 0 bytes, so each
        // 0 forces fwrite() to return a short count to the code under test.
        $stream = ScriptedStream::open(writeLimits: [2, 0, 3, 0, 100]);

        (new StreamWriter())->writeAll($stream, 'ABCDEFGH');

        self::assertSame('ABCDEFGH', ScriptedStream::$written);
    }

    public function testFailsWhenNoProgressIsMade(): void
    {
        $stream = ScriptedStream::open(writeLimits: [3]);

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('after 3 of 8 bytes');

        (new StreamWriter())->writeAll($stream, 'ABCDEFGH');
    }

    public function testReportsWriteFailure(): void
    {
        $readOnly = fopen(__FILE__, 'rb');
        self::assertIsResource($readOnly);

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('Stream write failed');

        (new StreamWriter())->writeAll($readOnly, 'data');
    }
}
