<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Zones\Http\Controllers\Api\ZoneController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('zones')
    ->name('api.zones.')
    ->group(function (): void {
        Route::get('/availability', [ZoneController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateZone->value.'|'.Permission::UpdateZone->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('zones')
    ->name('api.zones.')
    ->group(function (): void {
        Route::get('/', [ZoneController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyZone->value)
            ->name('index');

        Route::post('/', [ZoneController::class, 'store'])
            ->middleware('permission:'.Permission::CreateZone->value)
            ->name('store');

        Route::post('/bulk-delete', [ZoneController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteZone->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ZoneController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreZone->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ZoneController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewZone->value)
            ->name('show');

        Route::put('/{uuid}', [ZoneController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateZone->value)
            ->name('update');

        Route::patch('/{uuid}', [ZoneController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateZone->value)
            ->name('patch');

        Route::delete('/{uuid}', [ZoneController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteZone->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [ZoneController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreZone->value)
            ->name('restore');
    });
