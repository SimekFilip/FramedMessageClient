<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RuntimeException;
use SplFileInfo;

final readonly class TemporaryDirectory
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/framed-' . bin2hex(random_bytes(8));

        if (!mkdir($this->path, 0700)) {
            throw new RuntimeException('Cannot create temporary directory');
        }
    }

    public function file(string $name): string
    {
        return $this->path . '/' . $name;
    }

    /**
     * Removes the directory and the files in it (no subdirectories are used).
     */
    public function remove(): void
    {
        /** @var SplFileInfo $file */
        foreach (new FilesystemIterator($this->path) as $file) {
            unlink($file->getPathname());
        }

        rmdir($this->path);
    }
}
