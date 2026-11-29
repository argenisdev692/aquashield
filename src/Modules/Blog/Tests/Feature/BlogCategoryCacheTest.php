<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Modules\Blog\Support\BlogCategoryCache;
use Tests\TestCase;

uses(TestCase::class);

it('invalidates both public cache versions', function (): void {
    Cache::shouldReceive('forever')->twice()->andReturnTrue();

    expect(BlogCategoryCache::flush())->toBeTrue();
});

it('retries a false version write and reports overall failure', function (): void {
    Cache::shouldReceive('forever')
        ->with('blog_categories.public.cache_version', Mockery::type('string'))
        ->times(3)
        ->andReturnFalse();
    Cache::shouldReceive('forever')
        ->with('content.public.cache_version', Mockery::type('string'))
        ->once()
        ->andReturnTrue();

    expect(BlogCategoryCache::flush())->toBeFalse();
});
