<?php

declare(strict_types=1);

namespace Tests\Unit\Encoding;

use App\Encoding\EncodingConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EncodingConverterTest extends TestCase
{
    /**
     * Expected values are written as explicit bytes, independent of this file's encoding.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function conversions(): iterable
    {
        yield 'ASCII unchanged' => ['PAYMENT|12345|100.50|HRK', 'PAYMENT|12345|100.50|HRK'];
        yield 'Croatian uppercase' => ["\xC8\xC6\xAE\xA9\xD0", "\xC4\x8C\xC4\x86\xC5\xBD\xC5\xA0\xC4\x90"];
        yield 'Croatian lowercase' => ["\xBE\xE6\xE8\xB9\xF0", "\xC5\xBE\xC4\x87\xC4\x8D\xC5\xA1\xC4\x91"];
        yield 'mixed' => ["ID|\xC8a\xE8|1", "ID|\xC4\x8Ca\xC4\x8D|1"];
        // 0xA1 is "Ą" in ISO-8859-2 but "¡" in ISO-8859-1.
        yield 'differs from Latin-1' => ["\xA1", "\xC4\x84"];
    }

    #[DataProvider('conversions')]
    public function testConvertsIso88592ToUtf8(string $input, string $expected): void
    {
        self::assertSame($expected, (new EncodingConverter())->toUtf8($input));
    }
}
