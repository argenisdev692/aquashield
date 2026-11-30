<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Post\Http\Controllers\Api\PostApiController;
use Modules\Post\Http\Controllers\Api\PublicPostController;
use Modules\Post\Http\Controllers\PostAiController;
use Shared\Domain\Enums\Permission;

Route::middleware('throttle:landing-public')->group(function (): void {
    Route::get('/public/posts', [PublicPostController::class, 'index'])->name('api.posts.public');
    Route::get('/public/posts/{slug}', [PublicPostController::class, 'show'])->name('api.posts.public.show');
    Route::get('/public/blog-categories/{uuid}/posts', [PublicPostController::class, 'categoryPosts'])
        ->whereUuid('uuid')
        ->name('api.posts.public.category');
});

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('posts')
    ->name('api.posts.')
    ->group(function (): void {
        Route::get('/', [PostApiController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyPost->value)
            ->name('index');

        Route::post('/ai/topics', [PostAiController::class, 'suggestTopics'])
            ->middleware([
                'permission:'.Permission::CreatePost->value,
                'throttle:post-ai-assist',
                'throttle:post-ai-topics-daily',
            ])
            ->name('ai.topics');

        Route::post('/ai/generate', [PostAiController::class, 'generateContent'])
            ->middleware([
                'permission:'.Permission::CreatePost->value,
                'throttle:post-ai-generate',
                'throttle:post-ai-generate-daily',
            ])
            ->name('ai.generate');

        Route::get('/ai/generations/{uuid}', [PostAiController::class, 'generationStatus'])
            ->middleware(['permission:'.Permission::CreatePost->value, 'throttle:post-ai-status'])
            ->whereUuid('uuid')
            ->name('ai.generation-status');

        Route::post('/bulk-delete', [PostApiController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeletePost->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [PostApiController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestorePost->value)
            ->name('bulk-restore');

        Route::post('/', [PostApiController::class, 'store'])
            ->middleware('permission:'.Permission::CreatePost->value)
            ->name('store');

        Route::get('/{uuid}', [PostApiController::class, 'show'])
            ->middleware('permission:'.Permission::ViewPost->value)
            ->whereUuid('uuid')
            ->name('show');

        Route::put('/{uuid}', [PostApiController::class, 'update'])
            ->middleware('permission:'.Permission::UpdatePost->value)
            ->whereUuid('uuid')
            ->name('update');

        Route::patch('/{uuid}', [PostApiController::class, 'update'])
            ->middleware('permission:'.Permission::UpdatePost->value)
            ->whereUuid('uuid')
            ->name('patch');

        Route::delete('/{uuid}', [PostApiController::class, 'destroy'])
            ->middleware('permission:'.Permission::DeletePost->value)
            ->whereUuid('uuid')
            ->name('destroy');

        Route::post('/{uuid}/restore', [PostApiController::class, 'restore'])
            ->middleware('permission:'.Permission::RestorePost->value)
            ->whereUuid('uuid')
            ->name('restore');
    });
