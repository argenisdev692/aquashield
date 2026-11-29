<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;

/** @extends Factory<PostAiGenerationEloquentModel> */
final class PostAiGenerationFactory extends Factory
{
    protected $model = PostAiGenerationEloquentModel::class;

    public function definition(): array
    {
        return [
            'topic' => fake()->sentence(),
            'angle' => null,
            'key_trend' => null,
            'provider' => 'anthropic',
            'model' => 'claude-sonnet-5-5',
            'image_mode' => 'none',
            'status' => 'queued',
            'stage_message' => 'Queued.',
            'progress' => 0,
            'iteration' => 0,
            'result' => null,
            'error_message' => null,
            'created_by' => User::factory(),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'completed',
            'stage_message' => 'Draft ready for staff review.',
            'progress' => 100,
            'iteration' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'failed',
            'stage_message' => 'Generation failed.',
            'error_message' => 'Generation failed. Re-run it for this topic.',
            'finished_at' => now(),
        ]);
    }
}
