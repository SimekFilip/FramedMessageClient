<?php

declare(strict_types=1);

namespace App\Protocol;

use App\IO\StreamException;
use App\IO\StreamReader;

/**
 * Reads frames from a binary stream. Shared by the client (file) and the server (socket).
 */
final readonly class FrameReader
{
    public function __construct(
        private StreamReader $streamReader,
    ) {
    }

    /**
     * @param resource $stream
     *
     * @return Frame|null null on a clean EOF between frames
     *
     * @throws InvalidFrameException on a protocol violation or truncated data
     * @throws StreamException       if the stream itself fails
     *
     * @phpstan-impure each call consumes the stream
     */
    public function read($stream): ?Frame
    {
        $header = $this->streamReader->read($stream, Frame::HEADER_SIZE);

        if ($header === '') {
            return null;
        }

        // Validated before the payload is read, so a bad length is rejected immediately.
        $length = Frame::decodeLength($header);
        $payload = $this->streamReader->read($stream, $length);

        if (strlen($payload) !== $length) {
            throw new InvalidFrameException(
                sprintf('Truncated payload: expected %d bytes, got %d', $length, strlen($payload)),
            );
        }

        return new Frame($header, $payload);
    }
}
