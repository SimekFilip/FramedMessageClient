<?php

declare(strict_types=1);

namespace App\Server;

use App\IO\StreamException;
use App\Logging\Logger;
use App\Persistence\PersistenceException;
use App\Protocol\FrameReader;
use App\Protocol\InvalidFrameException;
use RuntimeException;

/**
 * Blocking TCP server that handles one connection at a time, which keeps the
 * receive order unambiguous and avoids concurrent writes.
 */
final class Server
{
    private bool $stopRequested = false;

    public function __construct(
        private readonly FrameReader $frameReader,
        private readonly MessageProcessor $processor,
        private readonly Logger $logger,
        private readonly int $ioTimeout,
    ) {
    }

    /**
     * Accepts connections until stop() is called.
     *
     * @throws RuntimeException if the server cannot listen or stops being able to
     */
    public function run(string $host, int $port): void
    {
        $server = @stream_socket_server(sprintf('tcp://%s:%d', $host, $port), $errorCode, $errorMessage);

        if ($server === false) {
            throw new RuntimeException(sprintf('Cannot listen on %s:%d: %s', $host, $port, $errorMessage));
        }

        // Reports the actual port, which matters when port 0 was requested.
        $this->logger->info('Server listening on ' . stream_socket_get_name($server, false));

        try {
            while (!$this->stopRequested) {
                $read = [$server];
                $write = $except = null;

                // Wake up regularly to notice a stop request.
                error_clear_last();
                $ready = @stream_select($read, $write, $except, 1);

                if ($ready === false) {
                    $this->assertInterruptedBySignal(error_get_last()['message'] ?? 'unknown error');
                    continue;
                }

                if ($ready === 0) {
                    continue;
                }

                $connection = @stream_socket_accept($server, 0, $peer);

                if ($connection !== false) {
                    $this->handle($connection, $peer ?? 'unknown peer');
                }
            }
        } finally {
            fclose($server);
            $this->logger->info('Server stopped');
        }
    }

    /**
     * Takes effect once the current frame has been processed. While a read is
     * blocked, that can take up to the I/O timeout.
     */
    public function stop(): void
    {
        $this->stopRequested = true;
    }

    /**
     * A signal interrupting the wait is expected. Any other failure would most likely
     * repeat on every attempt, so it is fatal instead of causing a silent busy loop.
     *
     * @throws RuntimeException
     */
    private function assertInterruptedBySignal(string $error): void
    {
        // PHP exposes the error number only in the warning text; 4 is EINTR.
        if (!str_contains($error, 'Unable to select [4]')) {
            throw new RuntimeException('Cannot wait for connections: ' . $error);
        }
    }

    /**
     * A failure ends only this connection. After a framing error the next frame
     * boundary is unknown, so reading on would be unsafe.
     *
     * @param resource $connection
     */
    private function handle($connection, string $peer): void
    {
        $this->logger->info('Client connected: ' . $peer);
        $frames = 0;

        try {
            // Without a timeout a silent client could block the server indefinitely.
            if (!stream_set_timeout($connection, $this->ioTimeout)) {
                throw new StreamException('Cannot set the connection timeout');
            }

            while (!$this->stopRequested && ($frame = $this->frameReader->read($connection)) !== null) {
                $this->processor->process($frame);
                $frames++;
            }
        } catch (InvalidFrameException $exception) {
            $this->logger->error('Invalid frame: ' . $exception->getMessage());
        } catch (StreamException $exception) {
            $this->logger->error('Connection failure: ' . $exception->getMessage());
        } catch (PersistenceException $exception) {
            $this->logger->error('Persistence failure: ' . $exception->getMessage());
        } finally {
            fclose($connection);
            $this->logger->info(sprintf('Connection closed: %s, frames processed: %d', $peer, $frames));
        }
    }
}
