<?php

declare(strict_types=1);

namespace App\Protocol;

/**
 * One protocol frame: a 2-byte unsigned big-endian length followed by that many
 * payload bytes. An inconsistent instance cannot be constructed.
 */
final readonly class Frame
{
    public const int HEADER_SIZE = 2;
    public const int MIN_PAYLOAD_SIZE = 1;
    public const int MAX_PAYLOAD_SIZE = 4096;

    /**
     * @param string $header  original header bytes
     * @param string $payload original, undecoded payload bytes
     *
     * @throws InvalidFrameException
     */
    public function __construct(
        public string $header,
        public string $payload,
    ) {
        $declared = self::decodeLength($header);

        if ($declared !== strlen($payload)) {
            throw new InvalidFrameException(
                sprintf('Header declares %d payload bytes but %d were given', $declared, strlen($payload)),
            );
        }
    }

    /**
     * @return int<1, 4096>
     *
     * @throws InvalidFrameException if the header is incomplete or the length is out of range
     */
    public static function decodeLength(string $header): int
    {
        if (strlen($header) !== self::HEADER_SIZE) {
            throw new InvalidFrameException(
                sprintf('Truncated header: expected %d bytes, got %d', self::HEADER_SIZE, strlen($header)),
            );
        }

        // Two bytes, most significant first; always within 0-65535.
        $length = ord($header[0]) << 8 | ord($header[1]);

        if ($length < self::MIN_PAYLOAD_SIZE || $length > self::MAX_PAYLOAD_SIZE) {
            throw new InvalidFrameException(sprintf(
                'Invalid payload length %d: allowed range is %d-%d',
                $length,
                self::MIN_PAYLOAD_SIZE,
                self::MAX_PAYLOAD_SIZE,
            ));
        }

        return $length;
    }

    public function toBytes(): string
    {
        return $this->header . $this->payload;
    }
}
