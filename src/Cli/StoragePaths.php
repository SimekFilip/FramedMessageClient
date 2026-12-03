<?php

declare(strict_types=1);

namespace App\Cli;

use InvalidArgumentException;

/**
 * Guards against the output file and the database being one file: appending
 * messages to a SQLite database would corrupt it.
 */
final class StoragePaths
{
    /** The database itself and the files SQLite creates next to it. */
    private const array DATABASE_SUFFIXES = ['', '-journal', '-wal', '-shm'];

    private const int MAX_LINKS = 40;

    /**
     * Must be called before either file is opened.
     *
     * @throws InvalidArgumentException
     */
    public static function assertSeparate(string $outputPath, string $databasePath): void
    {
        foreach ([$outputPath, $databasePath] as $path) {
            // A URI is another spelling of a path that the comparison below would not see through.
            if (preg_match('~\A(?:file:|[a-z][a-z0-9+.-]+://)~i', $path) === 1) {
                throw new InvalidArgumentException(sprintf('"%s" must be a plain file path, not a URI', $path));
            }
        }

        // SQLite would accept this and lose every transaction when the process ends.
        if ($databasePath === ':memory:') {
            throw new InvalidArgumentException('Option --db must be a file; ":memory:" would not persist anything');
        }

        clearstatcache(true);

        // SQLite names its side files after the target of a linked database. The supplied
        // name is checked as well, to stay on the safe side.
        foreach ([$databasePath, self::resolve($databasePath)] as $database) {
            foreach (self::DATABASE_SUFFIXES as $suffix) {
                if (self::isSameFile($outputPath, $database . $suffix)) {
                    throw new InvalidArgumentException('Options --output and --db must not refer to the same file');
                }
            }
        }
    }

    private static function isSameFile(string $first, string $second): bool
    {
        // Existing files are compared by identity, which also covers symbolic and hard links.
        if (file_exists($first) && file_exists($second)) {
            $a = stat($first);
            $b = stat($second);

            return $a !== false && $b !== false && $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];
        }

        return self::resolve($first) === self::resolve($second);
    }

    /**
     * Canonical form of a path whose file may not exist yet.
     */
    private static function resolve(string $path): string
    {
        for ($links = 0; $links < self::MAX_LINKS && is_link($path); $links++) {
            $target = (string) readlink($path);
            $path = str_starts_with($target, '/') ? $target : dirname($path) . '/' . $target;
        }

        $directory = realpath(dirname($path));

        return $directory === false ? $path : $directory . '/' . basename($path);
    }
}
