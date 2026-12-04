<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\TypeDamages\Http\Controllers\Api\TypeDamageController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('type-damages')
    ->name('api.type-damages.')
    ->group(function (): void {
        Route::get('/availability', [TypeDamageController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateTypeDamage->value.'|'.Permission::UpdateTypeDamage->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('type-damages')
    ->name('api.type-damages.')
    ->group(function (): void {
        Route::get('/', [TypeDamageController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyTypeDamage->value)
            ->name('index');

        Route::post('/', [TypeDamageController::class, 'store'])
            ->middleware('permission:'.Permission::CreateTypeDamage->value)
            ->name('store');

        Route::post('/bulk-delete', [TypeDamageController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteTypeDamage->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [TypeDamageController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreTypeDamage->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [TypeDamageController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewTypeDamage->value)
            ->name('show');

        Route::put('/{uuid}', [TypeDamageController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateTypeDamage->value)
            ->name('update');

        Route::patch('/{uuid}', [TypeDamageController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateTypeDamage->value)
            ->name('patch');

        Route::delete('/{uuid}', [TypeDamageController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteTypeDamage->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [TypeDamageController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreTypeDamage->value)
            ->name('restore');
    });
