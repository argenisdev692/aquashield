<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Speech;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Shared\Domain\Ports\SpeechSynthesizerPort;
use Shared\Infrastructure\Http\ConnectionRetry;
use Throwable;

/**
 * ElevenLabs text-to-speech adapter.
 *
 * The provider returns raw audio bytes; the port exposes base64 so the caller
 * can hand the payload to StoragePort without knowing the transport. Missing
 * credentials or a malformed voice id degrade to null (the renderer keeps the
 * script and ships without audio) instead of failing a paid generation.
 */
final readonly class ElevenLabsSpeechSynthesizer implements SpeechSynthesizerPort
{
    public function synthesize(
        string $text,
        ?string $voiceId = null,
        ?string $language = null,
        ?string $model = null,
    ): ?array {
        $apiKey = trim((string) config('services.elevenlabs.api_key', ''));
        $voiceId = trim($voiceId ?? (string) config('services.elevenlabs.voice_id', ''));
        $baseUrl = trim((string) config('services.elevenlabs.base_url', 'https://api.elevenlabs.io/v1'));
        $timeout = max(5, (int) config('services.elevenlabs.timeout', 30));

        if ($apiKey === '' || $voiceId === '' || trim($text) === '') {
            return null;
        }

        // Voice ids are the ~20-character dashboard ids. A display name such
        // as "Rachel" would otherwise produce a billed 404 on every attempt.
        if (preg_match('/^[A-Za-z0-9]{15,}$/', $voiceId) !== 1) {
            Log::warning('elevenlabs.voice_id_invalid', [
                'hint' => 'Set ELEVENLABS_VOICE_ID to the voice id from the ElevenLabs dashboard, not the display name.',
            ]);

            return null;
        }

        try {
            $response = Http::withHeaders([
                'xi-api-key' => $apiKey,
                'Accept' => 'audio/mpeg',
            ])
                ->timeout($timeout)
                ->retry(ConnectionRetry::ATTEMPTS, 500, ConnectionRetry::neverSent(...), throw: false)
                ->post(
                    rtrim($baseUrl === '' ? 'https://api.elevenlabs.io/v1' : $baseUrl, '/')
                        .'/text-to-speech/'.rawurlencode($voiceId),
                    [
                        'text' => $text,
                        'model_id' => (string) ($model ?? config('services.elevenlabs.model_id', 'eleven_multilingual_v2')),
                        'voice_settings' => [
                            'stability' => 0.5,
                            'similarity_boost' => 0.75,
                        ],
                    ],
                );
        } catch (Throwable $exception) {
            Log::warning('elevenlabs.request_failed', ['exception' => $exception::class]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('elevenlabs.request_failed', ['status' => $response->status()]);

            return null;
        }

        $audio = $response->body();

        if ($audio === '') {
            return null;
        }

        return [
            'base64' => base64_encode($audio),
            'mime' => $response->header('Content-Type') ?: 'audio/mpeg',
        ];
    }
}
