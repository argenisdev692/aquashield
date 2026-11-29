<?php

declare(strict_types=1);

namespace Modules\Post\Application\Commands;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostAiGenerationData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Application\Ports\PostGenerationDispatcherPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Shared\Domain\Ports\AuditPort;

final readonly class StartPostContentGenerationHandler
{
    public function __construct(
        private PostAiGenerationRepositoryPort $generations,
        private PostGenerationDispatcherPort $dispatcher,
        private AuditPort $audit,
    ) {}

    public function handle(GeneratePostContentData $data, Authenticatable $causer): PostAiGenerationData
    {
        $causerId = (int) $causer->getAuthIdentifier();

        $generation = $this->generations->create([
            'topic' => $data->topic,
            'angle' => $data->angle,
            'key_trend' => $data->keyTrend,
            'provider' => $data->provider,
            'model' => $data->model,
            'image_mode' => $data->imageMode->value,
            'status' => PostAiGenerationStatus::Draft->value,
            'progress' => 0,
            'iteration' => 0,
            'created_by' => $causerId,
        ]);

        $this->dispatcher->dispatch($generation->uuid, $data, $causerId);

        $generation = $this->generations->findByUuid($generation->uuid) ?? $generation;

        if ($generation->status === PostAiGenerationStatus::Draft->value) {
            $generation = $this->generations->update($generation->uuid, [
                'status' => PostAiGenerationStatus::Queued->value,
                'stage_message' => 'Queued — waiting for a worker.',
            ]);
        }

        $this->audit->log(
            event: 'post.ai.generation_started',
            subject: null,
            properties: [
                'generation_uuid' => $generation->uuid,
                'provider' => $data->provider,
                'model' => $data->model,
                'image_mode' => $data->imageMode->value,
            ],
            causer: $causer,
            logName: 'post',
        );

        return $generation;
    }
}
