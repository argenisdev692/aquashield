<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Media;

use Illuminate\Support\Str;
use Modules\Campaigns\Application\Ports\VoiceoverGeneratorPort;
use Shared\Domain\Ports\SpeechSynthesizerPort;
use Shared\Domain\Ports\StoragePort;

final readonly class CampaignVoiceoverGenerator implements VoiceoverGeneratorPort
{
    public function __construct(
        private SpeechSynthesizerPort $speech,
        private StoragePort $storage,
    ) {}

    public function generate(string $text, ?string $voiceId, ?string $language, string $pathPrefix): array
    {
        $audio = $this->speech->synthesize($text, $voiceId, $language);

        if ($audio === null) {
            throw new \RuntimeException('The voiceover provider is unavailable or misconfigured.');
        }

        $bytes = base64_decode($audio['base64'], true);

        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('The voiceover provider returned an empty payload.');
        }

        $path = $this->storage->put(
            rtrim($pathPrefix, '/').'/'.Str::uuid7().'.mp3',
            $bytes,
            'private',
        );

        return [
            'path' => $path,
            'mime' => $audio['mime'],
            'bytes' => strlen($bytes),
            'provider' => 'elevenlabs',
            'model' => (string) config('services.elevenlabs.model_id', 'eleven_multilingual_v2'),
        ];
    }
}
