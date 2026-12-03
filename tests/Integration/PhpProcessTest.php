<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PhpProcess;
use Tests\Support\TemporaryDirectory;

final class PhpProcessTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testStopsWaitingForLogOnceProcessHasExited(): void
    {
        $process = new PhpProcess('server.php', ['--unknown=1'], $this->directory->file('server.log'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Process exited with code 2');

        try {
            $process->waitForLog('/Server listening/');
        } finally {
            $process->kill();
        }
    }
}
