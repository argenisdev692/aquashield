<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/**
 * Text-to-speech boundary used by modules that render voiceovers.
 *
 * Best-effort by contract: a missing credential, an invalid voice id or a
 * provider outage returns null; the caller keeps the script and ships the
 * package without audio rather than failing the whole generation.
 */
interface SpeechSynthesizerPort
{
    /**
     * @return array{base64: string, mime: string}|null
     */
    public function synthesize(
        string $text,
        ?string $voiceId = null,
        ?string $language = null,
        ?string $model = null,
    ): ?array;
}
