<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Post\Http\Controllers\PostAiController;
use Modules\Post\Http\Controllers\PostController;
use Shared\Domain\Enums\Permission;

/*
 * `loadRoutesFrom()` includes this file but does not add the web group.
 * The staff UI uses Fortify's session guard; the REST API remains token-only.
 */
Route::middleware('web')->group(function (): void {
    Route::middleware(['auth', 'verified', 'account.active', 'throttle:60,1'])
        ->prefix('posts')
        ->name('posts.')
        ->group(function (): void {
            Route::get('/', [PostController::class, 'index'])
                ->middleware('permission:'.Permission::ViewAnyPost->value)
                ->name('index');

            // Static paths precede `{uuid}` so the UUID constraint cannot
            // swallow the create or bulk endpoints.
            Route::get('/create', [PostController::class, 'create'])
                ->middleware('permission:'.Permission::CreatePost->value)
                ->name('create');

            Route::post('/', [PostController::class, 'store'])
                ->middleware('permission:'.Permission::CreatePost->value)
                ->name('store');

            Route::post('/bulk-delete', [PostController::class, 'bulkDelete'])
                ->middleware('permission:'.Permission::BulkDeletePost->value)
                ->name('bulk-delete');

            Route::post('/bulk-restore', [PostController::class, 'bulkRestore'])
                ->middleware('permission:'.Permission::BulkRestorePost->value)
                ->name('bulk-restore');

            /*
             * XHR JSON endpoints for the staff AI studio. Static `ai/*` paths
             * sit before `{uuid}` so the UUID constraint never swallows them.
             * The token API exposes the same controller under `/api/posts/ai`.
             */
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
                ->whereUuid('uuid')
                ->middleware(['permission:'.Permission::CreatePost->value, 'throttle:post-ai-status'])
                ->name('ai.generation-status');

            Route::get('/{uuid}/edit', [PostController::class, 'edit'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::UpdatePost->value)
                ->name('edit');

            Route::get('/{uuid}', [PostController::class, 'show'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::ViewPost->value)
                ->name('show');

            Route::put('/{uuid}', [PostController::class, 'update'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::UpdatePost->value)
                ->name('update');

            Route::delete('/{uuid}', [PostController::class, 'destroy'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::DeletePost->value)
                ->name('destroy');

            Route::patch('/{uuid}/restore', [PostController::class, 'restore'])
                ->whereUuid('uuid')
                ->middleware('permission:'.Permission::RestorePost->value)
                ->name('restore');
        });
});
