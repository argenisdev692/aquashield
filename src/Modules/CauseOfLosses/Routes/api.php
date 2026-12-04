<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CauseOfLosses\Http\Controllers\Api\CauseOfLossController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('cause-of-losses')
    ->name('api.cause-of-losses.')
    ->group(function (): void {
        Route::get('/availability', [CauseOfLossController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateCauseOfLoss->value.'|'.Permission::UpdateCauseOfLoss->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('cause-of-losses')
    ->name('api.cause-of-losses.')
    ->group(function (): void {
        Route::get('/', [CauseOfLossController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyCauseOfLoss->value)
            ->name('index');

        Route::post('/', [CauseOfLossController::class, 'store'])
            ->middleware('permission:'.Permission::CreateCauseOfLoss->value)
            ->name('store');

        Route::post('/bulk-delete', [CauseOfLossController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteCauseOfLoss->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [CauseOfLossController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreCauseOfLoss->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [CauseOfLossController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewCauseOfLoss->value)
            ->name('show');

        Route::put('/{uuid}', [CauseOfLossController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCauseOfLoss->value)
            ->name('update');

        Route::patch('/{uuid}', [CauseOfLossController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCauseOfLoss->value)
            ->name('patch');

        Route::delete('/{uuid}', [CauseOfLossController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteCauseOfLoss->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [CauseOfLossController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreCauseOfLoss->value)
            ->name('restore');
    });
