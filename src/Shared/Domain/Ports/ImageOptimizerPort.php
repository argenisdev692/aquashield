<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\Exceptions\ImageDecodingException;

/**
 * Re-encodes an uploaded image so it is safe to store and cheap to serve.
 *
 * Domain-pure: bytes in, bytes out. The module validates size and dimensions
 * before it calls, picks the object key and writes through `StoragePort`; this
 * port never touches storage or HTTP. The adapter strips metadata (a phone
 * photo carries its GPS position), so a caller cannot forget to.
 */
interface ImageOptimizerPort
{
    /**
     * @param string $binary the raw upload
     * @param int $quality 1 (smallest) to 100 (best)
     * @return string WebP bytes
     *
     * @throws ImageDecodingException when the bytes are not a decodable image
     */
    public function toWebp(string $binary, int $quality = 85): string;
}
