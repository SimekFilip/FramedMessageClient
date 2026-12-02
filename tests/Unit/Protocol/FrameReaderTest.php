<?php

declare(strict_types=1);

namespace Tests\Unit\Protocol;

use App\IO\StreamReader;
use App\Protocol\Frame;
use App\Protocol\FrameReader;
use App\Protocol\InvalidFrameException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MemoryStream;
use Tests\Support\ScriptedStream;

final class FrameReaderTest extends TestCase
{
    private FrameReader $frameReader;

    protected function setUp(): void
    {
        $this->frameReader = new FrameReader(new StreamReader());
    }

    public function testReadsSingleFrameAndThenCleanEof(): void
    {
        $stream = MemoryStream::containing("\x00\x03END");

        $frame = $this->frameReader->read($stream);

        self::assertNotNull($frame);
        self::assertSame("\x00\x03", $frame->header);
        self::assertSame('END', $frame->payload);
        self::assertSame("\x00\x03END", $frame->toBytes());
        self::assertNull($this->frameReader->read($stream));
    }

    public function testReadsConsecutiveFramesInOrder(): void
    {
        $stream = MemoryStream::containing("\x00\x01A\x00\x02BC");

        self::assertSame('A', $this->frameReader->read($stream)?->payload);
        self::assertSame('BC', $this->frameReader->read($stream)?->payload);
        self::assertNull($this->frameReader->read($stream));
    }

    public function testEmptyStreamIsCleanEof(): void
    {
        self::assertNull($this->frameReader->read(MemoryStream::containing('')));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validLengths(): iterable
    {
        yield 'minimum' => ["\x00\x01", 1];
        yield 'largest low byte' => ["\x00\xFF", 255];
        yield 'big-endian high byte' => ["\x01\x00", 256];
        yield 'maximum' => ["\x10\x00", 4096];
    }

    #[DataProvider('validLengths')]
    public function testAcceptsValidPayloadLength(string $header, int $length): void
    {
        $payload = str_repeat('x', $length);

        $frame = $this->frameReader->read(MemoryStream::containing($header . $payload));

        self::assertSame($payload, $frame?->payload);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedInput(): iterable
    {
        yield 'zero length' => ["\x00\x00", 'Invalid payload length 0:'];
        yield 'one above maximum' => ["\x10\x01" . str_repeat('x', 4097), 'Invalid payload length 4097:'];
        yield 'largest unsigned short' => ["\xFF\xFF", 'Invalid payload length 65535:'];
        yield 'truncated header' => ["\x00", 'Truncated header: expected 2 bytes, got 1'];
        yield 'missing payload' => ["\x00\x03", 'Truncated payload: expected 3 bytes, got 0'];
        yield 'truncated payload' => ["\x00\x03EN", 'Truncated payload: expected 3 bytes, got 2'];
    }

    #[DataProvider('malformedInput')]
    public function testRejectsMalformedInputForTheRightReason(string $bytes, string $reason): void
    {
        $this->expectException(InvalidFrameException::class);
        $this->expectExceptionMessage($reason);

        $this->frameReader->read(MemoryStream::containing($bytes));
    }

    public function testReconstructsFrameDeliveredOneByteAtATime(): void
    {
        $stream = ScriptedStream::open(["\x00", "\x03", 'E', 'N', 'D']);

        self::assertSame('END', $this->frameReader->read($stream)?->payload);
        self::assertNull($this->frameReader->read($stream));
    }

    public function testFrameCannotBeConstructedInconsistently(): void
    {
        $this->expectException(InvalidFrameException::class);

        new Frame("\x00\x04", 'END');
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function samples(): iterable
    {
        yield 'ASCII' => ['sample-input-ascii.bin', [24, 22, 3]];
        yield 'Croatian' => ['sample-input-hr.bin', [23, 22, 4]];
    }

    /**
     * @param list<int> $expectedLengths
     */
    #[DataProvider('samples')]
    public function testParsesProvidedSample(string $file, array $expectedLengths): void
    {
        $stream = fopen(__DIR__ . '/../../../samples/' . $file, 'rb');
        self::assertIsResource($stream);
        $lengths = [];

        while (($frame = $this->frameReader->read($stream)) !== null) {
            $lengths[] = strlen($frame->payload);
        }

        self::assertSame($expectedLengths, $lengths);
    }
}
