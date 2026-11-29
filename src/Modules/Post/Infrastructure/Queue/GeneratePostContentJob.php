<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Post\Application\Commands\GeneratePostContentHandler;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Throwable;

#[Queue('ai')]
#[Tries(1)]
#[Timeout(2100)]
#[UniqueFor(2400)]
final class GeneratePostContentJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly string $generationUuid,
        private readonly GeneratePostContentData $data,
        private readonly int $causerId,
    ) {}

    public function uniqueId(): string
    {
        return $this->generationUuid;
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping(
                'post-ai-user:'.$this->causerId,
                releaseAfter: 60,
                expiresAfter: 2400,
            ),
        ];
    }

    public function handle(
        GeneratePostContentHandler $generate,
        PostAiGenerationRepositoryPort $generations,
    ): void {
        $generation = $generations->findByUuid($this->generationUuid);

        if ($generation === null) {
            Log::warning('post.ai.generation.record_missing', [
                'uuid' => $this->generationUuid,
                'created_by' => $this->causerId,
            ]);

            return;
        }

        if (PostAiGenerationStatus::from($generation->status)->isTerminal()) {
            return;
        }

        $generations->update($this->generationUuid, ['started_at' => now()]);

        try {
            $draft = $generate->handle($this->generationUuid, $this->data);
            $generations->markCompleted($this->generationUuid, $draft);
        } catch (Throwable $exception) {
            Log::error('post.ai.generation.failed', [
                'uuid' => $this->generationUuid,
                'exception' => $exception::class,
            ]);

            $message = $exception instanceof PostGenerationUnavailableException
                ? $exception->getMessage()
                : 'Generation failed. Re-run it for this topic.';

            $this->markFailed($generations, $message);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('post.ai.generation.job_failed', [
            'uuid' => $this->generationUuid,
            'exception' => $exception !== null ? $exception::class : 'unknown',
        ]);

        $this->markFailed(
            app(PostAiGenerationRepositoryPort::class),
            'Generation did not finish (timeout or worker failure). Re-run it for this topic.',
        );
    }

    private function markFailed(PostAiGenerationRepositoryPort $generations, string $message): void
    {
        $generation = $generations->findByUuid($this->generationUuid);

        if ($generation === null || PostAiGenerationStatus::from($generation->status)->isTerminal()) {
            return;
        }

        $generations->markFailed($this->generationUuid, $message);
    }
}
