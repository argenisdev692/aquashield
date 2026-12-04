<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CauseOfLosses\Http\Controllers\CauseOfLossController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('cause-of-losses')
    ->name('cause-of-losses.')
    ->group(function (): void {
        Route::get('/availability', [CauseOfLossController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateCauseOfLoss->value.'|'.Permission::UpdateCauseOfLoss->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('cause-of-losses')
    ->name('cause-of-losses.')
    ->group(function (): void {
        Route::get('/', [CauseOfLossController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyCauseOfLoss->value)
            ->name('index');

        Route::get('/create', [CauseOfLossController::class, 'create'])
            ->middleware('permission:'.Permission::CreateCauseOfLoss->value)
            ->name('create');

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

        Route::get('/{uuid}/edit', [CauseOfLossController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCauseOfLoss->value)
            ->name('edit');

        Route::put('/{uuid}', [CauseOfLossController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCauseOfLoss->value)
            ->name('update');

        Route::delete('/{uuid}', [CauseOfLossController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteCauseOfLoss->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [CauseOfLossController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreCauseOfLoss->value)
            ->name('restore');
    });
