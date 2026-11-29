<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Support\BlogCategoryCache;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }

    Cache::flush();
});

it('serves an active-only typed public envelope without authentication or internal ids', function (): void {
    $active = BlogCategory::factory()->create(['blog_category_name' => 'Roofing']);
    BlogCategory::factory()->suspended()->create(['blog_category_name' => 'Suspended']);
    BlogCategory::factory()->create(['blog_category_name' => 'Deleted'])->delete();

    $this->getJson('/api/public/blog-categories')
        ->assertOk()
        ->assertJsonPath('data.0.uuid', $active->uuid)
        ->assertJsonPath('data.0.blog_category_name', 'Roofing')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('per_page', 15)
        ->assertJsonPath('total', 1)
        ->assertJsonMissingPath('data.0.id')
        ->assertJsonMissingPath('data.0.user_id')
        ->assertJsonMissingPath('data.0.created_by')
        ->assertJsonMissingPath('data.0.deleted_at');
});

it('returns a typed public detail envelope and 404 for unknown or inactive categories', function (): void {
    $active = BlogCategory::factory()->create();
    $suspended = BlogCategory::factory()->suspended()->create();
    $deleted = BlogCategory::factory()->create();
    $deleted->delete();

    $this->getJson("/api/public/blog-categories/{$active->uuid}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $active->uuid)
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.user_id')
        ->assertJsonMissingPath('data.created_by')
        ->assertJsonMissingPath('data.deleted_at');

    $this->getJson("/api/public/blog-categories/{$suspended->uuid}")->assertNotFound();
    $this->getJson("/api/public/blog-categories/{$deleted->uuid}")->assertNotFound();
    $this->getJson('/api/public/blog-categories/'.Str::uuid7())->assertNotFound();
    $this->getJson('/api/public/blog-categories/not-a-uuid')->assertNotFound();
});

it('defaults to fifteen rows and caps public pagination at one hundred', function (): void {
    BlogCategory::factory()->count(16)->create();

    $this->getJson('/api/public/blog-categories')
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('per_page', 15)
        ->assertJsonPath('current_page', 1)
        ->assertJsonPath('total', 16);

    $this->getJson('/api/public/blog-categories?per_page=100')
        ->assertOk()
        ->assertJsonPath('per_page', 100)
        ->assertJsonCount(16, 'data');

    $this->getJson('/api/public/blog-categories?per_page=500')->assertStatus(422);
    $this->getJson('/api/public/blog-categories?per_page=0')->assertStatus(422);
    $this->getJson('/api/public/blog-categories?page=10001')->assertStatus(422);
});

it('serves cached public reads from a serializing cache store', function (): void {
    $default = config('cache.default');
    config(['cache.default' => 'database']);
    Cache::store('database')->flush();

    try {
        $category = BlogCategory::factory()->create(['blog_category_name' => 'Serialized']);

        $this->getJson('/api/public/blog-categories')
            ->assertOk()
            ->assertJsonPath('data.0.blog_category_name', 'Serialized');

        $this->getJson('/api/public/blog-categories')
            ->assertOk()
            ->assertJsonPath('data.0.blog_category_name', 'Serialized');

        $this->getJson("/api/public/blog-categories/{$category->uuid}")
            ->assertOk()
            ->assertJsonPath('data.blog_category_name', 'Serialized');

        $this->getJson("/api/public/blog-categories/{$category->uuid}")
            ->assertOk()
            ->assertJsonPath('data.blog_category_name', 'Serialized');
    } finally {
        config(['cache.default' => $default]);
        Cache::store('database')->flush();
    }
});

it('invalidates cached public lists and details when the cache version is flushed', function (): void {
    $this->getJson('/api/public/blog-categories')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $category = BlogCategory::factory()->create(['blog_category_name' => 'Cached After Flush']);
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertOk();

    $this->getJson('/api/public/blog-categories')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    BlogCategoryCache::flush();

    $this->getJson('/api/public/blog-categories')
        ->assertOk()
        ->assertJsonPath('data.0.blog_category_name', 'Cached After Flush');
    $this->getJson("/api/public/blog-categories/{$category->uuid}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $category->uuid);

    $category->update(['status' => BlogCategory::STATUS_SUSPENDED]);
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertOk();

    BlogCategoryCache::flush();
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertNotFound();
});
