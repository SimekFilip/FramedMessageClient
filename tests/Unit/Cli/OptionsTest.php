<?php

declare(strict_types=1);

namespace Tests\Unit\Cli;

use App\Cli\Options;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    public function testGivenValuesOverrideDefaults(): void
    {
        $options = Options::parse(['--port=1234'], ['port' => '9000', 'host' => 'localhost']);

        self::assertSame(1234, $options->integer('port', 1, 65535));
        self::assertSame('localhost', $options->string('host'));
    }

    #[TestWith(['--prot=1', 'Unknown option --prot'])]
    #[TestWith(['--port', 'expected --name=value'])]
    #[TestWith(['--port=', 'expected --name=value'])]
    #[TestWith(['--port=abc', 'must be an integer'])]
    #[TestWith(['--port=65536', 'must be an integer'])]
    public function testRejectsInvalidArgument(string $argument, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        Options::parse([$argument], ['port' => '9000'])->integer('port', 1, 65535);
    }

    public function testRequiresOptionWithoutDefault(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing required option --input');

        Options::parse([], ['input' => null])->string('input');
    }
}
