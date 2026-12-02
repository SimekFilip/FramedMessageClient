<?php

declare(strict_types=1);

namespace App\Encoding;

final class EncodingConverter
{
    /**
     * ISO-8859-2 assigns a character to every byte value, so any payload can be converted.
     */
    public function toUtf8(string $payload): string
    {
        return mb_convert_encoding($payload, 'UTF-8', 'ISO-8859-2');
    }
}
