<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

final class MemoryStream
{
    /**
     * @return resource an in-memory stream positioned at the start of $contents
     */
    public static function containing(string $contents)
    {
        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Cannot open memory stream');
        }

        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }
}
