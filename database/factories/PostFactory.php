<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;

/** @extends Factory<PostEloquentModel> */
final class PostFactory extends Factory
{
    protected $model = PostEloquentModel::class;

    public function definition(): array
    {
        $title = fake()->unique()->sentence(6);

        return [
            'post_title' => $title,
            'post_title_slug' => Str::slug($title),
            'post_content' => '<p>'.fake()->paragraph().'</p>',
            'post_excerpt' => fake()->sentence(),
            'post_cover_image' => null,
            'meta_title' => $title,
            'meta_description' => fake()->sentence(),
            'meta_keywords' => 'restoration, water mitigation',
            'category_id' => BlogCategory::factory(),
            'user_id' => User::factory(),
            'post_status' => 'draft',
            'scheduled_at' => null,
            'published_at' => null,
            'is_ai_generated' => false,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'post_status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'post_status' => 'scheduled',
            'scheduled_at' => now()->addHour(),
        ]);
    }

    public function aiGenerated(): static
    {
        return $this->state(fn (): array => [
            'is_ai_generated' => true,
            'ai_provider' => 'anthropic',
            'ai_generated_at' => now(),
        ]);
    }
}
