<?php

declare(strict_types=1);

namespace App\IO;

final class StreamWriter
{
    /**
     * Writes every byte of $data, repeating fwrite() after partial writes.
     *
     * @param resource $stream blocking, writable stream
     *
     * @throws StreamException if the data cannot be written completely
     */
    public function writeAll($stream, string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            error_clear_last();
            $bytes = @fwrite($stream, substr($data, $written));

            if ($bytes !== false && $bytes > 0) {
                $written += $bytes;
                continue;
            }

            $reason = match (true) {
                stream_get_meta_data($stream)['timed_out'] => 'timed out',
                $bytes === false => error_get_last()['message'] ?? 'unknown error',
                default => 'no progress',
            };

            throw new StreamException(sprintf('Stream write failed after %d of %d bytes: %s', $written, $length, $reason));
        }
    }
}
