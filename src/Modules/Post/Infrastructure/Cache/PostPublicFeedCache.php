<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Cache;

use BadMethodCallException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Blog\Support\BlogCategoryCache;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Throwable;

final readonly class PostPublicFeedCache implements PostPublicFeedCachePort
{
    private const string VERSION_KEY = 'content.public.cache_version';

    private const string TAG = 'content_public';

    private const int TTL_MINUTES = 5;

    /** @template T @param callable(): T $callback @return T */
    public function remember(string $key, callable $callback): mixed
    {
        try {
            $version = (string) Cache::get(self::VERSION_KEY, '1');
        } catch (Throwable $exception) {
            Log::warning('post.public_cache.read_failed', ['exception' => $exception::class]);

            return $callback();
        }

        $versionedKey = "{$key}.v{$version}";
        $ttl = now()->addMinutes(self::TTL_MINUTES);
        $tagged = true;

        try {
            $cached = Cache::tags([self::TAG])->get($versionedKey);

            if ($cached !== null) {
                return $cached;
            }
        } catch (BadMethodCallException) {
            $tagged = false;
        } catch (Throwable $exception) {
            Log::warning('post.public_cache.read_failed', ['exception' => $exception::class]);

            return $callback();
        }

        if (! $tagged) {
            try {
                $cached = Cache::get($versionedKey);

                if ($cached !== null) {
                    return $cached;
                }
            } catch (Throwable $exception) {
                Log::warning('post.public_cache.read_failed', ['exception' => $exception::class]);

                return $callback();
            }
        }

        $value = $callback();

        try {
            if ($tagged) {
                Cache::tags([self::TAG])->put($versionedKey, $value, $ttl);
            } else {
                Cache::put($versionedKey, $value, $ttl);
            }
        } catch (BadMethodCallException) {
            try {
                Cache::put($versionedKey, $value, $ttl);
            } catch (Throwable $exception) {
                Log::warning('post.public_cache.write_failed', ['exception' => $exception::class]);
            }
        } catch (Throwable $exception) {
            Log::warning('post.public_cache.write_failed', ['exception' => $exception::class]);
        }

        return $value;
    }

    public function flush(): void
    {
        try {
            Cache::tags([self::TAG])->flush();
        } catch (Throwable) {
            // Versioned keys invalidate stores without tag support.
        }

        try {
            Cache::forever(self::VERSION_KEY, bin2hex(random_bytes(16)));
        } catch (Throwable $exception) {
            Log::warning('post.public_cache.flush_failed', [
                'key' => self::VERSION_KEY,
                'exception' => $exception::class,
            ]);
        }

        try {
            BlogCategoryCache::flush();
        } catch (Throwable $exception) {
            Log::warning('post.public_cache.blog_flush_failed', ['exception' => $exception::class]);
        }
    }
}
