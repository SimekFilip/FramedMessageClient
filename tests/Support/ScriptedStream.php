<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Stream wrapper that replays a script, making partial reads and writes deterministic.
 */
final class ScriptedStream
{
    private const string PROTOCOL = 'scripted';

    /** @var list<string|false> */
    private static array $reads = [];

    /** @var list<int> */
    private static array $writeLimits = [];

    public static string $written = '';

    private static bool $eofWhenDrained = true;

    /** @var resource|null set by PHP */
    public $context;

    /**
     * @param list<string|false> $reads          one entry per read call; false simulates a failure
     * @param list<int>          $writeLimits    maximum bytes accepted per write call; 0 once exhausted
     * @param bool               $eofWhenDrained false simulates a stream that stalls without EOF
     *
     * @return resource
     */
    public static function open(array $reads = [], array $writeLimits = [], bool $eofWhenDrained = true)
    {
        if (!in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }

        self::$reads = $reads;
        self::$writeLimits = $writeLimits;
        self::$written = '';
        self::$eofWhenDrained = $eofWhenDrained;

        $stream = fopen(self::PROTOCOL . '://test', 'r+b');

        if ($stream === false) {
            throw new RuntimeException('Cannot open scripted stream');
        }

        stream_set_read_buffer($stream, 0);

        return $stream;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_read(int $count): string|false
    {
        $next = array_shift(self::$reads) ?? '';

        if ($next === false) {
            return false;
        }

        if (strlen($next) > $count) {
            array_unshift(self::$reads, substr($next, $count));
        }

        return substr($next, 0, $count);
    }

    public function stream_write(string $data): int
    {
        $accepted = substr($data, 0, array_shift(self::$writeLimits) ?? 0);
        self::$written .= $accepted;

        return strlen($accepted);
    }

    public function stream_eof(): bool
    {
        return self::$eofWhenDrained && self::$reads === [];
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return false;
    }
}
