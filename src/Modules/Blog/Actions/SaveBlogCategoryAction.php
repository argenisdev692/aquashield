<?php

declare(strict_types=1);

namespace Modules\Blog\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;
use Shared\Domain\Ports\StoragePort;
use Throwable;

final readonly class SaveBlogCategoryAction
{
    public function __construct(private StoragePort $storage) {}

    /**
     * @param array{
     *     blog_category_name?: string,
     *     blog_category_slug?: string|null,
     *     blog_category_description?: string|null,
     *     blog_category_image?: UploadedFile|null,
     *     status?: string
     * } $attributes
     */
    public function execute(?BlogCategory $category, array $attributes, int $userId): BlogCategory
    {
        if (array_key_exists('blog_category_name', $attributes)) {
            $name = $attributes['blog_category_name'];
        } elseif ($category !== null) {
            $name = $category->blog_category_name;
        } else {
            throw new InvalidArgumentException('A blog category name is required.');
        }

        if ($name === '') {
            throw new InvalidArgumentException('A blog category name is required.');
        }

        $slug = $attributes['blog_category_slug'] ?? $category->blog_category_slug ?? Str::slug($name);

        if ($slug === '') {
            throw ValidationException::withMessages([
                'blog_category_slug' => 'A slug could not be generated from this name. Provide one explicitly.',
            ]);
        }

        $status = $attributes['status'] ?? $category->status ?? BlogCategory::STATUS_ACTIVE;
        $image = $attributes['blog_category_image'] ?? null;

        $values = [
            'blog_category_name' => $name,
            'blog_category_slug' => $slug,
            'status' => $status,
        ];

        if (array_key_exists('blog_category_description', $attributes)) {
            $values['blog_category_description'] = $attributes['blog_category_description'];
        }

        $previousImage = $category?->blog_category_image;
        $newImage = $image === null ? null : $this->storeImage($image);

        if ($newImage !== null) {
            $values['blog_category_image'] = $newImage;
        }

        try {
            $saved = DB::transaction(function () use ($category, $values, $userId): BlogCategory {
                if ($category === null) {
                    return BlogCategory::query()->create([
                        ...$values,
                        'user_id' => $userId,
                    ]);
                }

                $locked = BlogCategory::query()
                    ->whereUuid($category->uuid)
                    ->lockForUpdate()
                    ->firstOrFail();

                $locked->fill($values)->save();

                return $locked->refresh();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($newImage !== null) {
                $this->discardImage($newImage);
            }

            throw ValidationException::withMessages([
                $this->uniqueField($exception) => 'The value has already been taken.',
            ]);
        } catch (Throwable $exception) {
            if ($newImage !== null) {
                $this->discardImage($newImage);
            }

            throw $exception;
        }

        $cacheInvalidated = BlogCategoryCache::flush();

        if ($newImage !== null && $previousImage !== $newImage) {
            if ($cacheInvalidated) {
                $this->deleteStoredImage($previousImage);
            } else {
                logger()->warning('blog.category_image_cleanup_deferred', [
                    'category_uuid' => $saved->uuid,
                    'image' => $previousImage,
                ]);
            }
        }

        return $saved;
    }

    private function storeImage(UploadedFile $image): string
    {
        try {
            $decoded = ImageManager::usingDriver(GdDriver::class)
                ->decodeBinary($image->getContent());
            $encoded = $decoded->encodeUsingFormat(Format::WEBP, quality: 85, strip: true);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'blog_category_image' => 'The image could not be decoded safely.',
            ]);
        }

        return $this->storage->put(
            'blog-categories/'.Str::uuid7().'.webp',
            (string) $encoded,
            'public',
        );
    }

    private function uniqueField(UniqueConstraintViolationException $exception): string
    {
        $detail = strtolower($exception->getMessage().' '.json_encode($exception->errorInfo));

        return str_contains($detail, 'slug')
            ? 'blog_category_slug'
            : 'blog_category_name';
    }

    private function deleteStoredImage(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        try {
            if (! $this->storage->delete($path)) {
                logger()->warning('blog.category_image_delete_failed', ['image' => $path]);
            }
        } catch (Throwable $exception) {
            // The database write is already committed; an orphaned old object
            // must not turn a successful update into a false failure response.
            report($exception);
        }
    }

    private function discardImage(string $path): void
    {
        try {
            if (! $this->storage->delete($path)) {
                logger()->warning('blog.category_image_discard_failed', ['image' => $path]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
