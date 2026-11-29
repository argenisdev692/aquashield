<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\RenderedCoverImageData;
use Modules\Post\Application\Ports\PostCoverImageRendererPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;
use Shared\Domain\Ports\StoragePort;
use Shared\Infrastructure\AI\AIClientInterface;
use Throwable;

final readonly class PostCoverImageRenderer implements PostCoverImageRendererPort
{
    private const int MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private AIClientInterface $ai,
        private StoragePort $storage,
        private BrandImagePromptFactory $prompts,
        private PostGenerationProgressPort $progress,
    ) {}

    public function render(
        ?string $generationUuid,
        PostContentDraftData $draft,
        GeneratePostContentData $data,
    ): RenderedCoverImageData {
        $prompts = $this->prompts->layered($draft->coverImageConcept['title'], $draft->coverImageConcept['visual']);

        if (! $data->imageMode->rendersImage()) {
            return new RenderedCoverImageData(prompts: $prompts);
        }

        $this->progress->report($generationUuid, PostAiGenerationStatus::GeneratingImage, 'Generating the cover image…', 90);

        try {
            $image = $this->ai->generateImage(
                match ($data->imageMode) {
                    PostImageMode::Full => $this->prompts->composite($draft->coverImageConcept['title'], $draft->coverImageConcept['visual']),
                    PostImageMode::Base => $prompts['background'],
                    PostImageMode::None => $prompts['background'],
                },
                provider: (string) config('ai.post.image_provider', 'openai'),
                size: (string) config('ai.post.image_size', '3:2'),
                quality: 'high',
                model: (string) config('ai.post.image_model', 'gpt-image-2.6-sunburst'),
                timeoutSeconds: (int) config('ai.post.timeout', 120),
            );

            $bytes = base64_decode($image['base64'], true);

            if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES) {
                throw new \RuntimeException('The image provider returned an invalid payload.');
            }

            $encoded = ImageManager::usingDriver(GdDriver::class)
                ->decodeBinary($bytes)
                ->cover(1600, 900)
                ->encodeUsingFormat(Format::WEBP, quality: 90, strip: true)
                ->toString();

            $path = $this->storage->put(
                'posts/ai/'.($generationUuid ?? Str::uuid7()->toString()).'/cover.webp',
                $encoded,
                'public',
            );

            return new RenderedCoverImageData(
                prompts: $prompts,
                path: $path,
                url: $this->storage->publicUrl($path),
            );
        } catch (Throwable $exception) {
            Log::warning('post.render.image_failed', ['exception' => $exception::class]);

            return new RenderedCoverImageData(
                prompts: $prompts,
                errorMessage: 'The cover image could not be generated. The text draft remains available.',
            );
        }
    }
}
