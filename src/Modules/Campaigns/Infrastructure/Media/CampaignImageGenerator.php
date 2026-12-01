<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Media;

use Illuminate\Support\Str;
use Modules\Campaigns\Application\Ports\CampaignImageGeneratorPort;
use Shared\Domain\Ports\StoragePort;
use Shared\Infrastructure\AI\AIClientInterface;
use Shared\Infrastructure\Company\CompanyProfile;

/**
 * One scene image. The prompt comes from the approved storyboard; the adapter
 * only appends the brand/style suffix and the provider-specific size
 * vocabulary. Nothing here assumes a tech palette.
 */
final readonly class CampaignImageGenerator implements CampaignImageGeneratorPort
{
    public function __construct(
        private AIClientInterface $ai,
        private StoragePort $storage,
    ) {}

    public function generate(string $prompt, string $aspectRatio, string $pathPrefix): array
    {
        $provider = (string) config('ai.campaigns.image_provider', 'openai');
        $model = config('ai.campaigns.image_model');
        $company = CompanyProfile::data()['name'];
        $style = (string) config('ai.campaigns.image_style', 'photorealistic, natural light, editorial advertising photography');

        $fullPrompt = trim($prompt)
            ."\n\nBrand: {$company}. Style: {$style}. "
            .'No text overlays, no watermarks, no logos invented by the model.';

        $image = $this->ai->generateImage(
            $fullPrompt,
            provider: $provider,
            size: $this->size($aspectRatio, $provider),
            quality: 'high',
            model: is_string($model) && $model !== '' ? $model : null,
        );

        $bytes = base64_decode($image['base64'], true);

        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('The image provider returned an empty payload.');
        }

        $extension = str_contains($image['mime'], 'png') ? 'png' : 'jpg';
        $path = $this->storage->put(
            rtrim($pathPrefix, '/').'/'.Str::uuid7().'.'.$extension,
            $bytes,
            'private',
        );

        return [
            'path' => $path,
            'mime' => $image['mime'],
            'bytes' => strlen($bytes),
            'width' => null,
            'height' => null,
            'provider' => $provider,
            'model' => is_string($model) && $model !== '' ? $model : null,
        ];
    }

    private function size(string $aspectRatio, string $provider): string
    {
        if ($provider !== 'openai') {
            return match ($aspectRatio) {
                '1:1' => '1:1',
                '16:9' => '16:9',
                default => '9:16',
            };
        }

        return match ($aspectRatio) {
            '1:1' => '1024x1024',
            '16:9' => '1536x1024',
            default => '1024x1536',
        };
    }
}
