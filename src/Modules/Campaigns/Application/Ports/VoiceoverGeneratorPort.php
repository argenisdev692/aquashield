<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

interface VoiceoverGeneratorPort
{
    /**
     * @return array{path: string, mime: string, bytes: int, provider: string, model: string|null}
     */
    public function generate(string $text, ?string $voiceId, ?string $language, string $pathPrefix): array;
}
