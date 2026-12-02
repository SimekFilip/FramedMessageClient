<?php

declare(strict_types=1);

namespace App\IO;

final class StreamReader
{
    /**
     * Reads until $length bytes have arrived or the stream ends.
     *
     * A single fread() may return fewer bytes than requested, especially on a
     * TCP socket, so it is repeated. The result is shorter than $length only if
     * EOF was reached; the caller decides what a short result means.
     *
     * @param resource $stream blocking, readable stream
     * @param positive-int $length
     *
     * @throws StreamException on read failure, timeout, or a read that makes no progress
     */
    public function read($stream, int $length): string
    {
        $data = '';

        while (($remaining = $length - strlen($data)) > 0) {
            error_clear_last();
            $chunk = @fread($stream, $remaining);

            if ($chunk !== false && $chunk !== '') {
                $data .= $chunk;
                continue;
            }

            if (stream_get_meta_data($stream)['timed_out']) {
                throw new StreamException('Stream read timed out');
            }

            if ($chunk === false) {
                throw new StreamException('Stream read failed: ' . (error_get_last()['message'] ?? 'unknown error'));
            }

            if (feof($stream)) {
                break;
            }

            throw new StreamException('Stream read made no progress');
        }

        return $data;
    }
}
