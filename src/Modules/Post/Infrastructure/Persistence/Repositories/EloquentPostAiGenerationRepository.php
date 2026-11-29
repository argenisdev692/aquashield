<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Repositories;

use Modules\Post\Application\DTOs\GeneratedPostContentData;
use Modules\Post\Application\DTOs\PostAiGenerationData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;

final readonly class EloquentPostAiGenerationRepository implements PostAiGenerationRepositoryPort
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): PostAiGenerationData
    {
        return $this->toData(PostAiGenerationEloquentModel::query()->create($attributes));
    }

    public function findByUuid(string $uuid): ?PostAiGenerationData
    {
        $generation = PostAiGenerationEloquentModel::query()->where('uuid', $uuid)->first();

        return $generation === null ? null : $this->toData($generation);
    }

    public function findByUuidForUser(string $uuid, int $userId): ?PostAiGenerationData
    {
        $generation = PostAiGenerationEloquentModel::query()
            ->where('uuid', $uuid)
            ->where('created_by', $userId)
            ->first();

        return $generation === null ? null : $this->toData($generation);
    }

    /** @param array<string, mixed> $attributes */
    public function update(string $uuid, array $attributes): PostAiGenerationData
    {
        $generation = PostAiGenerationEloquentModel::query()->where('uuid', $uuid)->firstOrFail();
        $generation->update($attributes);

        return $this->toData($generation->refresh());
    }

    public function markProgress(
        string $uuid,
        string $status,
        string $message,
        int $progress,
        int $iteration,
    ): void {
        PostAiGenerationEloquentModel::query()->where('uuid', $uuid)->update([
            'status' => $status,
            'stage_message' => $message,
            'progress' => $progress,
            'iteration' => $iteration,
            'updated_at' => now(),
        ]);
    }

    public function markCompleted(string $uuid, GeneratedPostContentData $result): void
    {
        PostAiGenerationEloquentModel::query()->where('uuid', $uuid)->update([
            'status' => PostAiGenerationStatus::Completed->value,
            'stage_message' => 'Draft ready for staff review.',
            'progress' => 100,
            'iteration' => $result->iterationsRequired,
            'result' => $result->toArray(),
            'error_message' => null,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function markFailed(string $uuid, string $safeMessage): void
    {
        PostAiGenerationEloquentModel::query()->where('uuid', $uuid)->update([
            'status' => PostAiGenerationStatus::Failed->value,
            'stage_message' => 'Generation failed.',
            'error_message' => $safeMessage,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function toData(PostAiGenerationEloquentModel $generation): PostAiGenerationData
    {
        return new PostAiGenerationData(
            uuid: $generation->uuid,
            topic: $generation->topic,
            provider: $generation->provider,
            model: $generation->model,
            imageMode: $generation->image_mode->value,
            status: $generation->status->value,
            label: $generation->status->label(),
            stageMessage: $generation->stage_message,
            progress: $generation->progress,
            iteration: $generation->iteration,
            maxIterations: PostContentQualityEvaluator::MAX_ITERATIONS,
            isTerminal: $generation->status->isTerminal(),
            result: $generation->result === null ? null : GeneratedPostContentData::from($generation->result),
            errorMessage: $generation->error_message,
        );
    }
}
