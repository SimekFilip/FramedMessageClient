<?php

declare(strict_types=1);

namespace App\Logging;

/**
 * Minimal operational logging, one line per event.
 */
final readonly class Logger
{
    /**
     * @param resource $stream
     */
    public function __construct(
        private mixed $stream,
    ) {
    }

    public function info(string $message): void
    {
        $this->log('INFO', $message);
    }

    public function warning(string $message): void
    {
        $this->log('WARNING', $message);
    }

    public function error(string $message): void
    {
        $this->log('ERROR', $message);
    }

    private function log(string $level, string $message): void
    {
        fwrite($this->stream, sprintf("%s [%s] %s\n", date(DATE_ATOM), $level, $message));
    }
}
