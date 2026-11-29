<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Blog\Models\BlogCategory;

/**
 * @extends Factory<BlogCategory>
 */
class BlogCategoryFactory extends Factory
{
    /** @var class-string<BlogCategory> */
    protected $model = BlogCategory::class;

    /**
     * @return array{
     *     blog_category_name: string,
     *     blog_category_slug: string,
     *     blog_category_description: string|null,
     *     blog_category_image: null,
     *     status: string,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        $name = ucwords(fake()->unique()->words(3, asText: true));

        return [
            'blog_category_name' => $name,
            'blog_category_slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
            'blog_category_description' => fake()->optional()->sentence(),
            'blog_category_image' => null,
            'status' => BlogCategory::STATUS_ACTIVE,
            'user_id' => null,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => BlogCategory::STATUS_SUSPENDED,
        ]);
    }
}
