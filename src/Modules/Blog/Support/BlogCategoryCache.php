<?php

declare(strict_types=1);

namespace Modules\Blog\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BlogCategoryCache
{
    private const string VERSION_KEY = 'blog_categories.public.cache_version';

    private const int TTL_MINUTES = 5;

    /**
     * @template T
     *
     * @param Closure(): T $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        $cacheKey = 'blog_categories.public.'.$key;

        try {
            $version = (string) Cache::get(self::VERSION_KEY, '0');
            $cacheKey .= '.v'.$version;

            /** @var T|null $cached */
            $cached = Cache::get($cacheKey);

            if ($cached !== null && ! is_array($cached)) {
                // A pre-fix deployment may have cached Spatie Data objects,
                // which this store cannot unserialize safely.
                Log::warning('blog.category_cache.corrupt', ['type' => get_debug_type($cached)]);
                $cached = null;
            }

            if ($cached !== null) {
                return $cached;
            }
        } catch (Throwable $exception) {
            Log::warning('blog.category_cache.read_failed', ['exception' => $exception::class]);

            return $callback();
        }

        $value = $callback();

        try {
            Cache::put($cacheKey, $value, now()->addMinutes(self::TTL_MINUTES));
        } catch (Throwable $exception) {
            Log::warning('blog.category_cache.write_failed', ['exception' => $exception::class]);
        }

        return $value;
    }

    public static function flush(): bool
    {
        $version = bin2hex(random_bytes(16));

        $categoryInvalidated = self::writeVersion(self::VERSION_KEY, $version);
        // Post public responses embed category data. A category mutation must
        // invalidate those versioned keys without importing the Post module.
        $contentInvalidated = self::writeVersion('content.public.cache_version', $version);

        return $categoryInvalidated && $contentInvalidated;
    }

    private static function writeVersion(string $key, string $version): bool
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                if (Cache::forever($key, $version)) {
                    return true;
                }

                Log::warning('blog.category_cache.flush_failed', [
                    'key' => $key,
                    'attempt' => $attempt,
                    'result' => false,
                ]);
            } catch (Throwable $exception) {
                Log::warning('blog.category_cache.flush_failed', [
                    'key' => $key,
                    'attempt' => $attempt,
                    'exception' => $exception::class,
                ]);
            }

            if ($attempt < 3) {
                usleep(100_000 * $attempt);
            }
        }

        Log::critical('blog.category_cache.flush_exhausted', ['key' => $key]);

        return false;
    }
}
