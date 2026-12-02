<?php

declare(strict_types=1);

namespace App\Client;

use App\IO\StreamException;
use App\IO\StreamWriter;
use App\Protocol\FrameReader;
use App\Protocol\InvalidFrameException;

/**
 * Forwards the frames of a binary file to the server, byte for byte and in order.
 * It knows the framing protocol only, never the payload's meaning.
 */
final readonly class Client
{
    public function __construct(
        private FrameReader $frameReader,
        private StreamWriter $streamWriter,
        private int $connectTimeout,
        private int $ioTimeout,
    ) {
    }

    /**
     * @return int number of frames sent
     *
     * @throws InvalidFrameException if the input file is malformed; earlier frames have already been sent
     * @throws StreamException       on file or network failure
     */
    public function sendFile(string $path, string $host, int $port): int
    {
        $input = $this->openInput($path);

        try {
            $connection = $this->connect($host, $port);

            try {
                $sent = 0;

                while (($frame = $this->frameReader->read($input)) !== null) {
                    $this->streamWriter->writeAll($connection, $frame->toBytes());
                    $sent++;
                }

                return $sent;
            } finally {
                fclose($connection);
            }
        } finally {
            fclose($input);
        }
    }

    /**
     * @return resource
     */
    private function openInput(string $path)
    {
        $input = is_dir($path) ? false : @fopen($path, 'rb');

        if ($input === false) {
            throw new StreamException(sprintf('Cannot open input file "%s"', $path));
        }

        return $input;
    }

    /**
     * @return resource
     */
    private function connect(string $host, int $port)
    {
        $connection = @stream_socket_client(
            sprintf('tcp://%s:%d', $host, $port),
            $errorCode,
            $errorMessage,
            $this->connectTimeout,
        );

        if ($connection === false) {
            throw new StreamException(sprintf('Cannot connect to %s:%d: %s', $host, $port, $errorMessage));
        }

        if (!stream_set_timeout($connection, $this->ioTimeout)) {
            fclose($connection);

            throw new StreamException('Cannot set the connection timeout');
        }

        return $connection;
    }
}
