<?php

declare(strict_types=1);

namespace App\Cli;

use InvalidArgumentException;

/**
 * Strict `--name=value` command-line options. Unlike getopt(), unknown or
 * malformed arguments are rejected instead of being silently ignored.
 */
final readonly class Options
{
    /**
     * @param array<string, string|null> $values
     */
    private function __construct(
        private array $values,
    ) {
    }

    /**
     * @param list<string>               $arguments arguments without the script name
     * @param array<string, string|null> $defaults  every accepted option; null marks a required one
     *
     * @throws InvalidArgumentException
     */
    public static function parse(array $arguments, array $defaults): self
    {
        $values = $defaults;

        foreach ($arguments as $argument) {
            if (preg_match('/\A--([a-z][a-z-]*)=(.+)\z/s', $argument, $matches) !== 1) {
                throw new InvalidArgumentException(sprintf('Invalid argument "%s": expected --name=value', $argument));
            }

            [, $name, $value] = $matches;

            if (!array_key_exists($name, $defaults)) {
                throw new InvalidArgumentException(sprintf('Unknown option --%s', $name));
            }

            $values[$name] = $value;
        }

        return new self($values);
    }

    public function string(string $name): string
    {
        return $this->values[$name]
            ?? throw new InvalidArgumentException(sprintf('Missing required option --%s', $name));
    }

    public function integer(string $name, int $min, int $max): int
    {
        $value = filter_var($this->string($name), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => $max],
        ]);

        if (!is_int($value)) {
            throw new InvalidArgumentException(sprintf('Option --%s must be an integer from %d to %d', $name, $min, $max));
        }

        return $value;
    }
}
