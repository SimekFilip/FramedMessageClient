<?php

declare(strict_types=1);

namespace Tests\Unit\IO;

use App\IO\StreamException;
use App\IO\StreamReader;
use PHPUnit\Framework\TestCase;
use Tests\Support\ScriptedStream;

final class StreamReaderTest extends TestCase
{
    public function testReassemblesDataDeliveredInFragments(): void
    {
        $stream = ScriptedStream::open(['A', 'BC', 'DEF']);

        self::assertSame('ABCDE', (new StreamReader())->read($stream, 5));
        self::assertSame('F', (new StreamReader())->read($stream, 1));
    }

    public function testReturnsShortResultOnlyAtEof(): void
    {
        $stream = ScriptedStream::open(['AB']);

        self::assertSame('AB', (new StreamReader())->read($stream, 5));
        self::assertSame('', (new StreamReader())->read($stream, 5));
    }

    public function testReportsReadFailure(): void
    {
        $stream = ScriptedStream::open(['A', false], eofWhenDrained: false);

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('Stream read failed');

        (new StreamReader())->read($stream, 5);
    }

    public function testDoesNotLoopForeverWhenNoProgressIsMade(): void
    {
        $stream = ScriptedStream::open(eofWhenDrained: false);

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('no progress');

        (new StreamReader())->read($stream, 1);
    }

    public function testReportsSocketTimeout(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertIsArray($pair);
        [$reader, $writer] = $pair;
        stream_set_timeout($reader, 0, 50_000);
        fwrite($writer, 'A');

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('timed out');

        (new StreamReader())->read($reader, 2);
    }
}
