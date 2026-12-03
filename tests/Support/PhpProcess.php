<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Runs one of the bin/ scripts as a real process. STDERR goes to a file, so the
 * process can never block on a full pipe. Every wait has a deadline. The process
 * handle is released once the exit has been observed; kill() guarantees that.
 */
final class PhpProcess
{
    private const float TIMEOUT = 10.0;

    /** @var resource */
    private $process;

    private ?int $exitCode = null;

    /**
     * @param list<string> $arguments
     */
    public function __construct(string $script, array $arguments, private readonly string $logFile)
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/' . $script, ...$arguments],
            [1 => ['file', $logFile . '.out', 'w'], 2 => ['file', $logFile, 'w']],
            $pipes,
        );

        if ($process === false) {
            throw new RuntimeException('Cannot start ' . $script);
        }

        $this->process = $process;
    }

    public function log(): string
    {
        return (string) file_get_contents($this->logFile);
    }

    /**
     * Waits until the log contains at least $count matches of $pattern. Fails as soon
     * as the process has exited without logging them.
     *
     * @return list<string> first capture group (or whole match) of each match
     */
    public function waitForLog(string $pattern, int $count = 1): array
    {
        $deadline = microtime(true) + self::TIMEOUT;

        do {
            // Checked before reading, so that the log of an exited process is complete.
            $exited = $this->hasExited();

            if (preg_match_all($pattern, $this->log(), $matches) >= $count) {
                return $matches[1] ?? $matches[0];
            }

            if ($exited) {
                throw new RuntimeException(sprintf(
                    "Process exited with code %d while waiting for %s. Log:\n%s",
                    $this->exitCode,
                    $pattern,
                    $this->log(),
                ));
            }

            usleep(10_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(sprintf("Timed out waiting for %s. Log:\n%s", $pattern, $this->log()));
    }

    public function waitForExit(): int
    {
        $deadline = microtime(true) + self::TIMEOUT;

        while (!$this->hasExited()) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException("Process did not exit. Log:\n" . $this->log());
            }

            usleep(10_000);
        }

        return (int) $this->exitCode;
    }

    /**
     * Does nothing if the process is already known to have exited.
     */
    public function signal(int $signal): void
    {
        if ($this->exitCode === null) {
            proc_terminate($this->process, $signal);
        }
    }

    public function kill(): void
    {
        if ($this->exitCode === null) {
            $this->signal(9);
            $this->waitForExit();
        }
    }

    /**
     * Records the exit code and releases the handle once the process has ended.
     */
    private function hasExited(): bool
    {
        if ($this->exitCode === null) {
            $status = proc_get_status($this->process);

            if (!$status['running']) {
                $this->exitCode = $status['exitcode'];
                proc_close($this->process);
            }
        }

        return $this->exitCode !== null;
    }
}
